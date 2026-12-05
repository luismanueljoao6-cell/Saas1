<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\DoisFatoresService;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ApiTokensTest extends TestCase
{
    use RefreshDatabase;

    private function utilizador(string $nif, string $email): User
    {
        $empresa = Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);

        return User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Admin '.$nif,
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

    private function tokenDaConta(User $user): string
    {
        return $user->createToken('sessao-teste')->plainTextToken;
    }

    public function test_emissao_exige_autenticacao_2fa_e_palavra_passe(): void
    {
        $this->postJson('/api/core/tokens', [
            'name' => 'Telemóvel',
            'password' => 'Senha-Forte-123!',
            'codigo' => '123456',
        ])->assertUnauthorized();

        $user = $this->utilizador('640000001', 'api-token-1@example.test');
        $this->withToken($this->tokenDaConta($user))
            ->postJson('/api/core/tokens', [
                'name' => 'Telemóvel',
                'password' => 'Senha-Forte-123!',
                'codigo' => '123456',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors('codigo');
    }

    public function test_emissao_so_entrega_permissoes_efetivas_e_define_expiracao(): void
    {
        $user = $this->utilizador('640000002', 'api-token-2@example.test');
        $this->ativarDoisFatores($user);

        PapeisCore::provisionar((int) $user->empresa_id);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($user->empresa_id);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        $user->assignRole('Administrador');
        $user->unsetRelation('roles')->unsetRelation('permissions');

        $resposta = $this->withToken($this->tokenDaConta($user))
            ->postJson('/api/core/tokens', [
                'name' => 'Aplicação móvel',
                'password' => 'Senha-Forte-123!',
                'codigo' => $this->codigoSeguinte($user),
                'abilities' => ['*', 'admin'],
            ])
            ->assertCreated()
            ->assertJsonPath('tipo', 'Bearer')
            ->assertJsonPath('nome', 'Aplicação móvel');

        $token = $user->tokens()->latest('id')->firstOrFail();
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->isFuture());
        $this->assertContains(PapeisCore::UTILIZADORES_VER, $token->abilities);
        $this->assertNotContains('*', $token->abilities);
        $this->assertNotContains('admin', $token->abilities);
        $this->assertNotEmpty($resposta->json('token'));

        $registrar->setPermissionsTeamId(null);
        $registrar->forgetCachedPermissions();
    }

    public function test_listagem_e_revogacao_so_afetam_tokens_da_propria_conta(): void
    {
        $a = $this->utilizador('640000003', 'api-token-3a@example.test');
        $b = $this->utilizador('640000004', 'api-token-3b@example.test');
        $tokenA = $a->createToken('A')->accessToken;
        $tokenB = $b->createToken('B')->accessToken;

        $this->withToken($this->tokenDaConta($a))->getJson('/api/core/tokens')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($this->tokenDaConta($a))->deleteJson('/api/core/tokens/'.$tokenB->id)
            ->assertNotFound();

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenB->id]);
        $this->withToken($this->tokenDaConta($a))->deleteJson('/api/core/tokens/'.$tokenA->id)
            ->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenA->id]);
    }

    public function test_revogar_todos_os_tokens_da_propria_conta(): void
    {
        $user = $this->utilizador('640000005', 'api-token-5@example.test');
        $user->createToken('um');
        $user->createToken('dois');

        $this->withToken($this->tokenDaConta($user))->deleteJson('/api/core/tokens')
            ->assertOk()->assertJsonPath('revogados', 3);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_desativar_2fa_revoga_todos_os_tokens(): void
    {
        $user = $this->utilizador('640000006', 'api-token-6@example.test');
        $user->createToken('dispositivo');
        $this->ativarDoisFatores($user);
        $user->createToken('novo-dispositivo');

        app(DoisFatoresService::class)->desativar($user);

        $this->assertSame(0, $user->tokens()->count());
        $this->assertFalse($user->fresh()->temDoisFatoresAtivos());
    }

    public function test_ability_api_exige_a_permissao_atual_do_utilizador_e_a_do_token(): void
    {
        $user = $this->utilizador('640000007', 'api-token-7@example.test');
        PapeisCore::provisionar((int) $user->empresa_id);

        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($user->empresa_id);
        $user->assignRole('Administrador');
        $user->unsetRelation('roles')->unsetRelation('permissions');

        Route::middleware(['auth:sanctum', 'tenant', 'api.permissao:core.utilizadores.ver'])
            ->get('/api/teste-permissao-core', fn () => response()->json(['ok' => true]));

        $tokenComPermissao = $user->createToken(
            'com-permissao',
            [PapeisCore::UTILIZADORES_VER]
        )->plainTextToken;

        $this->withToken($tokenComPermissao)
            ->getJson('/api/teste-permissao-core')
            ->assertOk();

        // Cada pedido deve autenticar novamente com o respetivo token.
        $this->app['auth']->forgetGuards();

        $tokenSemPermissao = $user->createToken('sem-permissao', [])->plainTextToken;

        $this->assertSame(
            [],
            $user->tokens()
                ->where('name', 'sem-permissao')
                ->firstOrFail()
                ->abilities
        );

        $this->withToken($tokenSemPermissao)
            ->getJson('/api/teste-permissao-core')
            ->assertForbidden();

        $registrar->setPermissionsTeamId(null);
        $registrar->forgetCachedPermissions();
    }
    public function test_limite_de_emissao_de_tokens_e_por_utilizador_mesmo_com_rotacao_de_ip(): void
    {
        $user = $this->utilizador('640000008', 'api-token-8@example.test');
        $this->ativarDoisFatores($user);
        $token = $this->tokenDaConta($user);

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$i])
                ->withToken($token)
                ->postJson('/api/core/tokens', [
                    'name' => 'Tentativa '.$i,
                    'password' => 'Palavra-passe-incorreta',
                    'codigo' => '000000',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('password');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->withToken($token)
            ->postJson('/api/core/tokens', [
                'name' => 'Tentativa válida',
                'password' => 'Senha-Forte-123!',
                'codigo' => $this->codigoSeguinte($user),
            ])
            ->assertTooManyRequests();
    }

}
