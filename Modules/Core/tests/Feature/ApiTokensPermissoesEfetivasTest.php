<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\DoisFatoresService;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * As abilities de um token novo seguem o resolver central do Core.
 */
class ApiTokensPermissoesEfetivasTest extends TestCase
{
    use RefreshDatabase;

    private function utilizador(string $nif, string $email): User
    {
        $empresa = Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);

        return User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$nif,
            'email' => $email,
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);
    }

    private function ativarDoisFatores(User $user): void
    {
        $service = app(DoisFatoresService::class);
        $segredo = $service->prepararAtivacao($user);
        $codigo = $service->codigo($segredo, $service->passoDe(now()->timestamp));
        $this->assertNotNull($service->confirmarAtivacao($user, $codigo));
        $user->refresh();
    }

    private function codigoSeguinte(User $user): string
    {
        $service = app(DoisFatoresService::class);

        return $service->codigo(
            $user->two_factor_secret,
            $service->passoDe(now()->timestamp) + 1,
        );
    }

    public function test_permissao_atribuida_diretamente_nao_entra_nas_abilities_do_token(): void
    {
        $user = $this->utilizador('650000001', 'api-token-direta@example.test');
        $this->ativarDoisFatores($user);

        PapeisCore::provisionar((int) $user->empresa_id);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($user->empresa_id);
        $user->givePermissionTo(PapeisCore::UTILIZADORES_VER);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        $this->withToken($user->createToken('sessao-teste')->plainTextToken)
            ->postJson('/api/core/tokens', [
                'name' => 'Permissao direta',
                'password' => 'Senha-Forte-123!',
                'codigo' => $this->codigoSeguinte($user),
            ])
            ->assertCreated();

        $token = $user->tokens()->where('name', 'Permissao direta')->firstOrFail();

        $this->assertNotContains(PapeisCore::UTILIZADORES_VER, $token->abilities);

        $registrar->setPermissionsTeamId(null);
        $registrar->forgetCachedPermissions();
    }

    public function test_concessao_delegada_ativa_entra_nas_abilities_do_token(): void
    {
        $user = $this->utilizador('650000002', 'api-token-delegada@example.test');
        $this->ativarDoisFatores($user);

        PapeisCore::provisionar((int) $user->empresa_id);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($user->empresa_id);
        $papel = Role::firstOrCreate([
            'name' => 'Utilizador',
            'guard_name' => 'web',
            'empresa_id' => $user->empresa_id,
        ]);
        $user->assignRole($papel);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        $this->assertFalse($user->fresh()->can(PapeisCore::UTILIZADORES_VER));

        $permissao = Permission::query()
            ->where('name', PapeisCore::UTILIZADORES_VER)
            ->where('guard_name', 'web')
            ->firstOrFail();

        DB::table('concessoes_permissoes')->insert([
            'empresa_id' => $user->empresa_id,
            'utilizador_id' => $user->id,
            'permissao_id' => $permissao->id,
            'concedida_por_id' => $user->id,
            'ativa' => true,
            'concedida_em' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken($user->createToken('sessao-teste')->plainTextToken)
            ->postJson('/api/core/tokens', [
                'name' => 'Permissao delegada',
                'password' => 'Senha-Forte-123!',
                'codigo' => $this->codigoSeguinte($user),
            ])
            ->assertCreated();

        $token = $user->tokens()->where('name', 'Permissao delegada')->firstOrFail();

        $this->assertContains(PapeisCore::UTILIZADORES_VER, $token->abilities);

        $registrar->setPermissionsTeamId(null);
        $registrar->forgetCachedPermissions();
    }
}
