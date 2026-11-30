<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\Core\Services\RegistoEmpresaService;
use Modules\Core\Support\PapeisCore;
use Modules\EstudioMusica\Support\PapeisEstudio;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * O provisionamento de um módulo não pode apagar as permissões de outro nem as
 * que o administrador tenha personalizado: o papel Administrador junta as
 * permissões do Core, do Armazém e do Estúdio.
 */
class ProvisionamentoPermissoesEntreModulosTest extends TestCase
{
    use RefreshDatabase;

    protected function registar(string $nif, string $email): User
    {
        // O Estúdio traz a Faturação, e esta aciona o provisionador do Armazém.
        return app(RegistoEmpresaService::class)->registar(
            ['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif],
            ['name' => 'Admin '.$nif, 'email' => $email, 'password' => 'Senha-segura-123'],
            ['estudio'],
        );
    }

    protected function pode(User $utilizador, string $permissao): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($utilizador->empresa_id);
        $registrar->forgetCachedPermissions();
        $utilizador->unsetRelation('roles')->unsetRelation('permissions');

        return $utilizador->can($permissao);
    }

    public function test_provisionar_o_estudio_nao_apaga_as_permissoes_do_core_nem_do_armazem(): void
    {
        $admin = $this->registar('540000001', 'entre-modulos-1@example.test');

        $this->assertTrue($this->pode($admin, PapeisCore::EMPRESA_GERIR), 'Perdeu a permissão do Core.');
        $this->assertTrue($this->pode($admin, 'armazem.ver'), 'Perdeu a permissão do Armazém.');
        $this->assertTrue($this->pode($admin, 'estudiomusica.gerir-salas'), 'Não tem a permissão do Estúdio.');
    }

    public function test_reprovisionar_o_estudio_mantem_as_permissoes_de_todos_os_modulos(): void
    {
        $admin = $this->registar('540000002', 'entre-modulos-2@example.test');

        PapeisEstudio::provisionar((int) $admin->empresa_id);
        PapeisEstudio::provisionar((int) $admin->empresa_id);

        $this->assertTrue($this->pode($admin, PapeisCore::UTILIZADORES_GERIR));
        $this->assertTrue($this->pode($admin, 'armazem.gerir'));
        $this->assertTrue($this->pode($admin, 'estudiomusica.emitir-cobranca'));
    }

    public function test_provisionar_o_estudio_preserva_permissoes_personalizadas_dos_papeis(): void
    {
        $admin = $this->registar('540000003', 'entre-modulos-3@example.test');
        $empresaId = (int) $admin->empresa_id;

        $personalizadaAdmin = Permission::firstOrCreate(['name' => 'teste.personalizada-admin', 'guard_name' => 'web']);
        $personalizadaRececao = Permission::firstOrCreate(['name' => 'teste.personalizada-rececao', 'guard_name' => 'web']);

        $papelAdmin = Role::where(['name' => 'Administrador', 'empresa_id' => $empresaId])->firstOrFail();
        $papelRececao = Role::where(['name' => PapeisEstudio::RECECAO, 'empresa_id' => $empresaId])->firstOrFail();

        $papelAdmin->givePermissionTo($personalizadaAdmin);
        $papelRececao->givePermissionTo($personalizadaRececao);

        PapeisEstudio::provisionar($empresaId);

        $this->assertTrue($papelAdmin->fresh()->hasPermissionTo('teste.personalizada-admin'));
        $this->assertTrue($papelRececao->fresh()->hasPermissionTo('teste.personalizada-rececao'));
        $this->assertTrue($papelAdmin->fresh()->hasPermissionTo('estudiomusica.gerir-salas'));
    }
}
