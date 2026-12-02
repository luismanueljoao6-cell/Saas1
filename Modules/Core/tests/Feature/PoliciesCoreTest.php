<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Models\Convite;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PoliciesCoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @param  array<int, string>  $permissoes
     * @return array{0: Empresa, 1: User}
     */
    protected function utilizador(string $nif, array $permissoes): array
    {
        $empresa = Empresa::create([
            'nome_comercial' => 'Empresa '.$nif,
            'nif' => $nif,
        ]);
        $empresa->aderirServicos(['faturacao']);

        $utilizador = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$nif,
            'email' => 'u'.$nif.'@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->id);
        $registrar->forgetCachedPermissions();

        foreach ($permissoes as $permissao) {
            Permission::firstOrCreate([
                'name' => $permissao,
                'guard_name' => 'web',
            ]);
        }

        $papel = Role::firstOrCreate([
            'name' => 'Gestor',
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]);

        if ($permissoes !== []) {
            $papel->givePermissionTo($permissoes);
        }

        $utilizador->assignRole($papel);

        return [$empresa, $utilizador];
    }

    protected function selecionarEquipa(User $utilizador): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($utilizador->empresa_id);
        $registrar->forgetCachedPermissions();

        // Reproduz o comportamento de IdentificarTenant: relações carregadas
        // antes da troca de equipa nunca podem ser reutilizadas entre empresas.
        $utilizador->unsetRelation('roles')->unsetRelation('permissions');
    }

    public function test_policies_dos_recursos_core_estao_registadas(): void
    {
        [$empresa, $gestor] = $this->utilizador('620000000', [
            PapeisCore::EMPRESA_GERIR,
            PapeisCore::UTILIZADORES_VER,
            PapeisCore::UTILIZADORES_CONVIDAR,
        ]);

        $this->selecionarEquipa($gestor);

        $this->assertFalse(Gate::forUser($gestor)->allows('view', $empresa));
        $this->assertFalse(Gate::forUser($gestor)->allows('update', $empresa));
        $this->assertTrue(Gate::forUser($gestor)->allows('viewAny', User::class));
        $this->assertTrue(Gate::forUser($gestor)->allows('viewAny', Convite::class));
        $this->assertTrue(Gate::forUser($gestor)->allows('create', Convite::class));
    }

    public function test_gestor_nao_gerencia_empresa_mesmo_com_permissao_herdada(): void
    {
        [$empresa, $gestor] = $this->utilizador('620000001', [PapeisCore::EMPRESA_GERIR]);

        $this->selecionarEquipa($gestor);
        $gate = Gate::forUser($gestor);

        $this->assertFalse($gate->allows('view', $empresa));
        $this->assertFalse($gate->allows('update', $empresa));
    }

    public function test_administrador_provisionado_so_gerencia_a_propria_empresa(): void
    {
        $empresaA = Empresa::create(['nome_comercial' => 'Empresa A', 'nif' => '620000014']);
        $empresaB = Empresa::create(['nome_comercial' => 'Empresa B', 'nif' => '620000015']);
        $admin = User::create([
            'empresa_id' => $empresaA->id,
            'name' => 'Administrador A',
            'email' => 'admin-a-empresa@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresaA->id);
        $admin->assignRole(Role::firstOrCreate([
            'name' => 'Administrador',
            'guard_name' => 'web',
            'empresa_id' => $empresaA->id,
        ]));
        PapeisCore::provisionar($empresaA->id);
        $this->selecionarEquipa($admin);

        $gate = Gate::forUser($admin);
        $this->assertTrue($gate->allows('view', $empresaA));
        $this->assertTrue($gate->allows('update', $empresaA));
        $this->assertTrue($gate->allows('manageServices', $empresaA));
        $this->assertFalse($gate->allows('view', $empresaB));
        $this->assertFalse($gate->allows('update', $empresaB));
    }

    public function test_gestor_nao_gerencia_servicos_mesmo_com_permissao_herdada(): void
    {
        [$empresa, $gestor] = $this->utilizador('620000003', [PapeisCore::SERVICOS_GERIR]);

        $this->selecionarEquipa($gestor);
        $gate = Gate::forUser($gestor);

        $this->assertFalse($gate->allows('manageServices', $empresa));
    }

    public function test_utilizadores_exigem_permissao_e_nao_podem_ser_geridos_fora_do_tenant(): void
    {
        [$empresaA, $gestorA] = $this->utilizador('620000005', [
            PapeisCore::UTILIZADORES_VER,
            PapeisCore::UTILIZADORES_GERIR,
        ]);
        [$empresaB] = $this->utilizador('620000007', []);

        $alvoA = User::create([
            'empresa_id' => $empresaA->id,
            'name' => 'Alvo da mesma empresa',
            'email' => 'alvo-mesma-empresa@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);
        $alvoB = User::create([
            'empresa_id' => $empresaB->id,
            'name' => 'Alvo de outra empresa',
            'email' => 'alvo-outra-empresa@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        $this->selecionarEquipa($gestorA);
        $gate = Gate::forUser($gestorA);

        $gestorAlvo = User::create([
            'empresa_id' => $empresaA->id,
            'name' => 'Outro Gestor',
            'email' => 'outro-gestor@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);
        $adminAlvo = User::create([
            'empresa_id' => $empresaA->id,
            'name' => 'Administrador Alvo',
            'email' => 'admin-alvo@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresaA->id);
        $gestorAlvo->assignRole(Role::firstOrCreate([
            'name' => 'Gestor',
            'guard_name' => 'web',
            'empresa_id' => $empresaA->id,
        ]));
        $adminAlvo->assignRole(Role::firstOrCreate([
            'name' => 'Administrador',
            'guard_name' => 'web',
            'empresa_id' => $empresaA->id,
        ]));

        $this->assertTrue($gate->allows('viewAny', User::class));
        $this->assertTrue($gate->allows('setActive', $alvoA));
        $this->assertFalse($gate->allows('setActive', $alvoB));
        $this->assertFalse($gate->allows('setActive', $gestorAlvo));
        $this->assertFalse($gate->allows('setActive', $adminAlvo));
        $this->assertFalse($gate->allows('resetTwoFactors', $gestorA));
        $this->assertFalse($gate->allows('resetTwoFactors', $alvoA));
    }

    public function test_convites_respeitam_permissao_e_empresa_proprietaria(): void
    {
        [$empresaA, $gestorA] = $this->utilizador('620000008', [
            PapeisCore::UTILIZADORES_VER,
            PapeisCore::UTILIZADORES_CONVIDAR,
        ]);
        [$empresaB] = $this->utilizador('620000009', [PapeisCore::UTILIZADORES_CONVIDAR]);

        $this->selecionarEquipa($gestorA);
        $gate = Gate::forUser($gestorA);
        $conviteA = new Convite(['empresa_id' => $empresaA->id]);
        $conviteB = new Convite(['empresa_id' => $empresaB->id]);

        $this->assertTrue($gate->allows('viewAny', Convite::class));
        $this->assertTrue($gate->allows('create', Convite::class));
        $this->assertTrue($gate->allows('revoke', $conviteA));
        $this->assertFalse($gate->allows('revoke', $conviteB));
    }

    public function test_cache_do_spatie_e_invalidada_ao_conceder_e_revogar_permissoes(): void
    {
        [$empresa, $utilizador] = $this->utilizador('620000011', []);
        $this->selecionarEquipa($utilizador);

        $papel = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('name', 'Gestor')
            ->firstOrFail();
        $permissao = Permission::firstOrCreate([
            'name' => 'core.cache.regressao',
            'guard_name' => 'web',
        ]);

        $this->assertFalse($utilizador->fresh()->can('core.cache.regressao'));

        $papel->givePermissionTo($permissao);
        $this->assertTrue($utilizador->fresh()->can('core.cache.regressao'));

        $papel->revokePermissionTo($permissao);
        $this->assertFalse($utilizador->fresh()->can('core.cache.regressao'));
    }

    public function test_utilizador_sem_permissoes_especificas_nao_acede_aos_recursos_core(): void
    {
        [$empresa, $utilizador] = $this->utilizador('620000012', []);

        $this->selecionarEquipa($utilizador);
        $gate = Gate::forUser($utilizador);

        $this->assertFalse($gate->allows('view', $empresa));
        $this->assertFalse($gate->allows('update', $empresa));
        $this->assertFalse($gate->allows('manageServices', $empresa));
        $this->assertFalse($gate->allows('viewAny', User::class));
        $this->assertFalse($gate->allows('viewAny', Convite::class));
        $this->assertFalse($gate->allows('create', Convite::class));
    }

    public function test_administrador_com_permissao_provisionada_pode_repor_2fa_de_outro_utilizador(): void
    {
        $empresa = Empresa::create([
            'nome_comercial' => 'Empresa 620000013',
            'nif' => '620000013',
        ]);
        $admin = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Administrador',
            'email' => 'admin-2fa@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);
        $alvo = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador',
            'email' => 'alvo-2fa@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->id);
        $admin->assignRole(Role::firstOrCreate([
            'name' => 'Administrador',
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]));
        PapeisCore::provisionar($empresa->id);
        $this->selecionarEquipa($admin);

        $this->assertTrue(Gate::forUser($admin)->allows('resetTwoFactors', $alvo));
    }

    public function test_permissao_de_consulta_nao_concede_gestao_de_utilizadores_ou_convites(): void
    {
        [, $leitor] = $this->utilizador('620000010', [PapeisCore::UTILIZADORES_VER]);

        $this->selecionarEquipa($leitor);
        $gate = Gate::forUser($leitor);

        $this->assertTrue($gate->allows('viewAny', User::class));
        $this->assertFalse($gate->allows('create', Convite::class));
    }
}
