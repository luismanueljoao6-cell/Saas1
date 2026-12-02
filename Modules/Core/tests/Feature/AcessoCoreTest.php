<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CORE-05: o Core decide exclusivamente pelas permissões provisionadas por empresa.
 */
class AcessoCoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @param  array<int, string>  $permissoes  dadas ao papel desta empresa
     * @return array{0: Empresa, 1: User}
     */
    protected function utilizador(string $nif, ?string $papel, array $permissoes = []): array
    {
        $empresa = Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
        $empresa->aderirServicos(['faturacao']);

        $utilizador = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$nif,
            'email' => 'u'.$nif.'@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        if ($papel !== null) {
            $registrar = app(PermissionRegistrar::class);
            $registrar->setPermissionsTeamId($empresa->id);

            $role = Role::firstOrCreate(['name' => $papel, 'guard_name' => 'web', 'empresa_id' => $empresa->id]);

            foreach ($permissoes as $permissao) {
                Permission::firstOrCreate(['name' => $permissao, 'guard_name' => 'web']);
            }

            if ($permissoes !== []) {
                $role->givePermissionTo($permissoes);
            }

            $utilizador->assignRole($role);
        }

        return [$empresa, $utilizador];
    }

    public function test_permissao_operacional_delegavel_chega_sem_ser_administrador(): void
    {
        Notification::fake();
        [, $gestor] = $this->utilizador('610000001', 'Gestor', [PapeisCore::UTILIZADORES_CONVIDAR]);

        $this->actingAs($gestor)
            ->post(route('core.utilizadores.store'), ['email' => 'gestor-convida@teste.test'])
            ->assertRedirect();
    }

    public function test_gestor_nao_gerencia_empresa_ou_servicos_mesmo_com_permissoes_herdadas(): void
    {
        [$empresa, $gestor] = $this->utilizador('610000012', 'Gestor', [
            PapeisCore::EMPRESA_GERIR,
            PapeisCore::SERVICOS_GERIR,
        ]);

        $this->actingAs($gestor)
            ->get(route('core.servicos.index'))
            ->assertForbidden();

        $this->actingAs($gestor)
            ->get(route('core.empresa.editar', $empresa))
            ->assertForbidden();
    }

    public function test_cada_permissao_abre_so_a_sua_area(): void
    {
        [, $gestor] = $this->utilizador('610000002', 'Gestor', [PapeisCore::UTILIZADORES_VER]);

        $this->actingAs($gestor)->get(route('core.utilizadores.index'))->assertOk();
        $this->actingAs($gestor)->get(route('core.servicos.index'))->assertForbidden();
    }

    public function test_administrador_sem_permissoes_explicitas_e_recusado(): void
    {
        [$empresa, $admin] = $this->utilizador('610000003', 'Administrador');

        $this->actingAs($admin)->get(route('core.servicos.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('core.utilizadores.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('core.empresa.editar', $empresa))->assertForbidden();
    }

    public function test_administrador_com_permissoes_provisionadas_mantem_o_acesso(): void
    {
        [$empresa, $admin] = $this->utilizador('610000010', 'Administrador');
        PapeisCore::provisionar($empresa->id);

        $this->actingAs($admin)->get(route('core.servicos.index'))->assertOk();
        $this->actingAs($admin)->get(route('core.utilizadores.index'))->assertOk();
        $this->actingAs($admin)->get(route('core.empresa.editar', $empresa))->assertOk();
    }

    public function test_provisionamento_dos_papeis_gestor_e_operador_respeita_o_teto_core(): void
    {
        [$empresa] = $this->utilizador('610000013', 'Administrador');
        PapeisCore::provisionar($empresa->id);

        $gestor = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Gestor',
            'email' => 'gestor-provisionado@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);
        $operador = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Operador',
            'email' => 'operador-provisionado@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
        $gestor->assignRole(Role::query()->where('empresa_id', $empresa->id)->where('name', 'Gestor')->firstOrFail());
        $operador->assignRole(Role::query()->where('empresa_id', $empresa->id)->where('name', 'Operador')->firstOrFail());

        $this->assertTrue($gestor->fresh()->can(PapeisCore::UTILIZADORES_VER));
        $this->assertTrue($gestor->fresh()->can(PapeisCore::UTILIZADORES_CONVIDAR));
        $this->assertTrue($gestor->fresh()->can(PapeisCore::UTILIZADORES_GERIR));
        $this->assertTrue($gestor->fresh()->can(PapeisCore::UTILIZADORES_PERMISSOES_DELEGAR));
        $this->assertFalse($gestor->fresh()->can(PapeisCore::EMPRESA_GERIR));
        $this->assertFalse($gestor->fresh()->can(PapeisCore::SERVICOS_GERIR));
        $this->assertFalse($gestor->fresh()->can(PapeisCore::UTILIZADORES_2FA_REPOR));
        $this->assertFalse($operador->fresh()->can(PapeisCore::UTILIZADORES_GERIR));
        $this->assertFalse($operador->fresh()->can(PapeisCore::UTILIZADORES_PERMISSOES_DELEGAR));
    }

    public function test_sem_papel_nem_permissoes_e_recusado_em_todo_o_core(): void
    {
        [$empresa, $sem] = $this->utilizador('610000004', null);

        $this->actingAs($sem)->get(route('core.servicos.index'))->assertForbidden();
        $this->actingAs($sem)->get(route('core.utilizadores.index'))->assertForbidden();
        $this->actingAs($sem)->get(route('core.empresa.editar', $empresa))->assertForbidden();
    }

    public function test_a_permissao_de_uma_empresa_nao_vale_na_outra(): void
    {
        [, $a] = $this->utilizador('610000005', 'Gestor', [PapeisCore::UTILIZADORES_VER]);
        [, $b] = $this->utilizador('610000006', 'Gestor');

        $this->actingAs($a)->get(route('core.utilizadores.index'))->assertOk();
        $this->actingAs($b)->get(route('core.utilizadores.index'))->assertForbidden();
    }

    public function test_convidar_exige_a_permissao_de_convidar(): void
    {
        Notification::fake();
        Mail::fake();
        [, $leitor] = $this->utilizador('610000007', 'Gestor', [PapeisCore::UTILIZADORES_VER]);
        [, $convidador] = $this->utilizador('610000008', 'Gestor', [PapeisCore::UTILIZADORES_CONVIDAR]);

        $this->actingAs($leitor)
            ->post(route('core.utilizadores.store'), ['email' => 'novo1@teste.test'])
            ->assertForbidden();

        $this->actingAs($convidador)
            ->post(route('core.utilizadores.store'), ['email' => 'novo2@teste.test'])
            ->assertRedirect();
    }

    public function test_pode_alguma_avalia_a_lista_pelo_gate_e_recusa_lista_vazia(): void
    {
        [, $gestor] = $this->utilizador('610000011', 'Gestor', [PapeisCore::UTILIZADORES_VER]);

        $this->assertTrue(Acesso::podeAlguma($gestor, [
            PapeisCore::SERVICOS_GERIR,
            PapeisCore::UTILIZADORES_VER,
        ]));
        $this->assertFalse(Acesso::podeAlguma($gestor, []));
        $this->assertFalse(Acesso::podeAlguma(null, [PapeisCore::UTILIZADORES_VER]));
    }

    public function test_acesso_recusa_sem_utilizador(): void
    {
        $this->assertFalse(Acesso::pode(null, PapeisCore::SERVICOS_GERIR));
    }

    public function test_verificar_permissoes_funciona_com_contexto_spatie_inicialmente_limpo(): void
    {
        [$empresa] = $this->utilizador('610000009', 'Administrador');
        $registrar = app(PermissionRegistrar::class);

        // Simula exatamente o arranque de um comando Artisan independente.
        $registrar->setPermissionsTeamId(null);
        $registrar->forgetCachedPermissions();

        $this->artisan('core:permissoes-verificar')->assertFailed();
        $this->assertNull($registrar->getPermissionsTeamId());

        PapeisCore::provisionar($empresa->id);
        $this->assertNull($registrar->getPermissionsTeamId());

        $this->artisan('core:permissoes-verificar')->assertSuccessful();
        $this->assertNull($registrar->getPermissionsTeamId());
    }
}
