<?php

namespace Modules\\Core\\Tests\\Feature;

use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Hash;
use Modules\\Core\\Models\\Empresa;
use Modules\\Core\\Models\\User;
use Modules\\Core\\Services\\DoisFatoresService;
use Modules\\Core\\Support\\PapeisCore;
use Spatie\\Permission\\PermissionRegistrar;
use Tests\\TestCase;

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

    public function test_emissao_so_entrega_abilities_efetivas_e_token_expira(): void
    {
        $user = $this->utilizador('640000002', 'api-token-2@example.test');
        $this->ativarDoisFatores($user);

        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($user->empresa_id);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        $user->assignRole('Administrador');
        $user->unsetRelation('roles')->unsetRelation('permissions');

        $service = app(DoisFatoresService::class);
        $codigo = $service->codigo($user->two_factor_secret, $service->passoDe(now()->timestamp));

        $resposta = $this->withToken($this->tokenDaConta($user))
            ->postJson('/api/core/tokens', [
                'name' => 'Aplicação móvel',
                'password' => 'Senha-Forte-123!',
                'codigo' => $codigo,
            ])
            ->assertCreated()
            ->assertJsonPath('tipo', 'Bearer')
            ->assertJsonPath('nome', 'Aplicação móvel');

        $token = $user->tokens()->latest('id')->firstOrFail();
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->isFuture());
        $this->assertContains(PapeisCore::UTILIZADORES_VER, $token->abilities);
        $this->assertNotContains('*', $token->abilities);
        $this->assertNotEmpty($resposta->json('token'));
        $registrar->setPermissionsTeamId(null);
    }

    public function test_listagem_e_revogacao_so_afetam_tokens_da_propria_conta(): void
    {
        $a = $this->utilizador('640000003', 'api-token-3a@example.test');
        $b = $this->utilizador('640000004', 'api-token-3b@example.test');
        $tokenA = $a->createToken('A')->accessToken;
        $tokenB = $b->createToken('B')->accessToken;

        $this->withToken($this->tokenDaConta($a))->getJson('/api/core/tokens')
            ->assertOk()->assertJsonCount(1, 'data');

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
}
