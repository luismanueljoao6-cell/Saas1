<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\CicloDeVidaEmpresaService;
use Modules\Core\Services\RegistoEmpresaService;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Catálogo de permissões do Core: o Administrador de cada empresa tem-nas, só
 * na sua empresa, e o provisionamento é aditivo e idempotente.
 */
class PermissoesCoreTest extends TestCase
{
    use RefreshDatabase;

    protected function registar(string $nif, string $email): User
    {
        return app(RegistoEmpresaService::class)->registar(
            ['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif],
            ['name' => 'Admin '.$nif, 'email' => $email, 'password' => 'Senha-segura-123'],
            ['faturacao'],
        );
    }

    /** Empresa que já existia antes das permissões do Core: papel Administrador sem permissões. */
    protected function empresaAntiga(string $nif, string $email): User
    {
        $empresa = Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);

        $utilizador = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Admin '.$nif,
            'email' => $email,
            'password' => 'Senha-segura-123',
        ]);

        $registrar = app(PermissionRegistrar::class);
        $equipaAnterior = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($empresa->id);

        $utilizador->assignRole(Role::firstOrCreate([
            'name' => 'Administrador',
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]));

        $registrar->setPermissionsTeamId($equipaAnterior);

        return $utilizador;
    }

    /** Avalia a permissão na empresa indicada (por omissão, a do próprio utilizador). */
    protected function pode(User $utilizador, string $permissao, ?int $empresaId = null): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresaId ?? $utilizador->empresa_id);
        $registrar->forgetCachedPermissions();
        $utilizador->unsetRelation('roles')->unsetRelation('permissions');

        return $utilizador->can($permissao);
    }

    public function test_o_registo_da_empresa_provisiona_os_papeis_core_com_os_limites_corretos(): void
    {
        $admin = $this->registar('530000001', 'core-perm-1@example.test');
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($admin->empresa_id);

        foreach (PapeisCore::PERMISSOES as $permissao) {
            $this->assertTrue($this->pode($admin, $permissao), "O Administrador devia ter {$permissao}.");
        }

        $gestor = Role::query()->where('name', 'Gestor')->where('empresa_id', $admin->empresa_id)->firstOrFail();
        $permissoesGestor = $gestor->permissions()->pluck('name')->all();
        $this->assertSame([], array_diff(PapeisCore::PERMISSOES_GESTOR, $permissoesGestor));
        $this->assertSame([], array_intersect(PapeisCore::PERMISSOES_RESERVADAS, $permissoesGestor));

        $operador = Role::query()->where('name', 'Operador')->where('empresa_id', $admin->empresa_id)->firstOrFail();
        $permissoesOperador = $operador->permissions()->pluck('name')->all();
        $this->assertSame([], array_intersect(PapeisCore::PERMISSOES, $permissoesOperador));
    }

    public function test_as_permissoes_do_core_nao_atravessam_empresas(): void
    {
        $adminA = $this->registar('530000002', 'core-perm-2a@example.test');
        $adminB = $this->empresaAntiga('530000003', 'core-perm-2b@example.test');

        // O papel Administrador da empresa B existe, mas não recebeu nada.
        $this->assertTrue($this->pode($adminA, PapeisCore::EMPRESA_GERIR));
        $this->assertFalse($this->pode($adminB, PapeisCore::EMPRESA_GERIR));

        // Sincronizar a A não dá nada à B.
        PapeisCore::provisionar((int) $adminA->empresa_id);
        $this->assertFalse($this->pode($adminB, PapeisCore::EMPRESA_GERIR));

        // O administrador da A, avaliado na empresa B, não tem nada.
        $this->assertFalse($this->pode($adminA, PapeisCore::EMPRESA_GERIR, (int) $adminB->empresa_id));

        // Só depois de a B ser sincronizada é que o seu administrador ganha as permissões.
        PapeisCore::provisionar((int) $adminB->empresa_id);
        $this->assertTrue($this->pode($adminB, PapeisCore::EMPRESA_GERIR));
    }

    public function test_provisionar_e_idempotente_e_nunca_retira_permissoes(): void
    {
        $admin = $this->registar('530000004', 'core-perm-3@example.test');
        $empresaId = (int) $admin->empresa_id;

        $papel = Role::where(['name' => 'Administrador', 'empresa_id' => $empresaId])->firstOrFail();
        $papel->givePermissionTo(Permission::firstOrCreate(['name' => 'teste.personalizada', 'guard_name' => 'web']));

        PapeisCore::provisionar($empresaId);
        PapeisCore::provisionar($empresaId);

        $nomes = $papel->fresh()->permissions->pluck('name')->all();

        $this->assertContains('teste.personalizada', $nomes);
        $this->assertSame(
            count(PapeisCore::PERMISSOES),
            count(array_intersect($nomes, PapeisCore::PERMISSOES)),
        );
        $this->assertSame(
            count(PapeisCore::PERMISSOES),
            Permission::query()->where('name', 'like', 'core.%')->count(),
        );
        $this->assertSame(1, Role::where(['name' => 'Administrador', 'empresa_id' => $empresaId])->count());
    }

    public function test_o_comando_sincroniza_as_empresas_existentes_e_ignora_as_eliminadas(): void
    {
        $adminAntigo = $this->empresaAntiga('530000005', 'core-perm-4a@example.test');
        $adminEliminada = $this->empresaAntiga('530000006', 'core-perm-4b@example.test');

        app(CicloDeVidaEmpresaService::class)->eliminar((int) $adminEliminada->empresa_id);

        $this->assertFalse($this->pode($adminAntigo, PapeisCore::UTILIZADORES_GERIR));
        $this->artisan('core:permissoes-verificar')->assertExitCode(1);

        $this->artisan('core:permissoes-sincronizar')->assertExitCode(0);

        $this->assertTrue($this->pode($adminAntigo, PapeisCore::UTILIZADORES_GERIR));
        $this->artisan('core:permissoes-verificar')->assertExitCode(0);

        $papelEliminada = Role::where(['name' => 'Administrador', 'empresa_id' => $adminEliminada->empresa_id])->firstOrFail();
        $this->assertSame(0, $papelEliminada->permissions()->count());
    }

    public function test_o_comando_aceita_uma_so_empresa_e_recusa_ids_invalidos(): void
    {
        $adminA = $this->empresaAntiga('530000007', 'core-perm-5a@example.test');
        $adminB = $this->empresaAntiga('530000008', 'core-perm-5b@example.test');

        $this->artisan('core:permissoes-sincronizar', ['--empresa' => (string) $adminA->empresa_id])->assertExitCode(0);

        $this->assertTrue($this->pode($adminA, PapeisCore::EMPRESA_GERIR));
        $this->assertFalse($this->pode($adminB, PapeisCore::EMPRESA_GERIR));

        $this->artisan('core:permissoes-sincronizar', ['--empresa' => 'abc'])->assertExitCode(1);
        $this->artisan('core:permissoes-sincronizar', ['--empresa' => '0'])->assertExitCode(1);
    }
}
