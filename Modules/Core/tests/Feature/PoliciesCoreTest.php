<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Models\Convite;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Policies\ConvitePolicy;
use Modules\Core\Policies\EmpresaPolicy;
use Modules\Core\Policies\UserPolicy;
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
    }

    public function test_policies_dos_recursos_core_estao_registadas(): void
    {
        [$empresa, $gestor] = $this->utilizador('620000000', [
            PapeisCore::EMPRESA_GERIR,
            PapeisCore::UTILIZADORES_VER,
            PapeisCore::UTILIZADORES_CONVIDAR,
        ]);

        $this->selecionarEquipa($gestor);

        $this->assertTrue(Gate::forUser($gestor)->allows('view', $empresa));
        $this->assertTrue(Gate::forUser($gestor)->allows('update', $empresa));
        $this->assertTrue(Gate::forUser($gestor)->allows('viewAny', User::class));
        $this->assertTrue(Gate::forUser($gestor)->allows('viewAny', Convite::class));
        $this->assertTrue(Gate::forUser($gestor)->allows('create', Convite::class));
    }

    public function test_empresa_so_pode_ser_consultada_e_alterada_pela_propria_empresa_com_permissao(): void
    {
        [$empresaA, $gestorA] = $this->utilizador('620000001', [PapeisCore::EMPRESA_GERIR]);
        [$empresaB] = $this->utilizador('620000002', [PapeisCore::EMPRESA_GERIR]);

        $this->selecionarEquipa($gestorA);
        $policy = app(EmpresaPolicy::class);

        $this->assertTrue($policy->view($gestorA, $empresaA));
        $this->assertTrue($policy->update($gestorA, $empresaA));
        $this->assertFalse($policy->view($gestorA, $empresaB));
        $this->assertFalse($policy->update($gestorA, $empresaB));
    }

    public function test_gestao_de_servicos_exige_permissao_especifica_e_tenant_proprietario(): void
    {
        [$empresaA, $gestorA] = $this->utilizador('620000003', [PapeisCore::SERVICOS_GERIR]);
        [$empresaB] = $this->utilizador('620000004', [PapeisCore::SERVICOS_GERIR]);

        $this->selecionarEquipa($gestorA);
        $policy = app(EmpresaPolicy::class);

        $this->assertTrue($policy->manageServices($gestorA, $empresaA));
        $this->assertFalse($policy->manageServices($gestorA, $empresaB));
    }

    public function test_utilizadores_exigem_permissao_e_nao_podem_ser_geridos_fora_do_tenant(): void
    {
        [, $gestorA] = $this->utilizador('620000005', [
            PapeisCore::UTILIZADORES_VER,
            PapeisCore::UTILIZADORES_GERIR,
        ]);
        [, $alvoA] = $this->utilizador('620000006', []);
        [, $alvoB] = $this->utilizador('620000007', []);

        $this->selecionarEquipa($gestorA);
        $policy = app(UserPolicy::class);

        $this->assertTrue($policy->viewAny($gestorA));
        $this->assertTrue($policy->setActive($gestorA, $alvoA));
        $this->assertFalse($policy->setActive($gestorA, $alvoB));
        $this->assertFalse($policy->resetTwoFactors($gestorA, $gestorA));
        $this->assertTrue($policy->resetTwoFactors($gestorA, $alvoA));
    }

    public function test_convites_respeitam_permissao_e_empresa_proprietaria(): void
    {
        [$empresaA, $gestorA] = $this->utilizador('620000008', [
            PapeisCore::UTILIZADORES_VER,
            PapeisCore::UTILIZADORES_CONVIDAR,
        ]);
        [$empresaB] = $this->utilizador('620000009', [PapeisCore::UTILIZADORES_CONVIDAR]);

        $this->selecionarEquipa($gestorA);
        $policy = app(ConvitePolicy::class);
        $conviteA = new Convite(['empresa_id' => $empresaA->id]);
        $conviteB = new Convite(['empresa_id' => $empresaB->id]);

        $this->assertTrue($policy->viewAny($gestorA));
        $this->assertTrue($policy->create($gestorA));
        $this->assertTrue($policy->revoke($gestorA, $conviteA));
        $this->assertFalse($policy->revoke($gestorA, $conviteB));
    }

    public function test_permissao_de_consulta_nao_concede_gestao_de_utilizadores_ou_convites(): void
    {
        [, $leitor] = $this->utilizador('620000010', [PapeisCore::UTILIZADORES_VER]);

        $this->selecionarEquipa($leitor);
        $this->assertTrue(app(UserPolicy::class)->viewAny($leitor));
        $this->assertFalse(app(ConvitePolicy::class)->create($leitor));
    }
}
