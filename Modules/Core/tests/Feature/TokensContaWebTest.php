<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\DoisFatoresService;
use Tests\TestCase;

class TokensContaWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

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

    private function dadosDeEmissao(User $user, array $extra = []): array
    {
        return array_merge([
            'name' => 'Aplicação móvel',
            'password' => 'Senha-Forte-123!',
            'codigo' => $this->codigoSeguinte($user),
        ], $extra);
    }

    public function test_visitante_e_enviado_para_o_login(): void
    {
        $this->get(route('core.seguranca.tokens.index'))
            ->assertRedirect(route('core.login'));

        $this->post(route('core.seguranca.tokens.store'), [])
            ->assertRedirect(route('core.login'));
    }

    public function test_sem_2fa_nao_ha_formulario_e_a_emissao_e_recusada(): void
    {
        $user = $this->utilizador('650000001', 'tokens-web-1@example.test');

        $this->actingAs($user)
            ->get(route('core.seguranca.tokens.index'))
            ->assertOk()
            ->assertSee('Ativa primeiro a verificação em dois passos');

        $this->actingAs($user)
            ->post(route('core.seguranca.tokens.store'), [
                'name' => 'Telemóvel',
                'password' => 'Senha-Forte-123!',
                'codigo' => '123456',
            ])
            ->assertSessionHasErrors('codigo');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_emissao_pela_conta_mostra_o_token_uma_so_vez(): void
    {
        $user = $this->utilizador('650000002', 'tokens-web-2@example.test');
        $this->ativarDoisFatores($user);

        $resposta = $this->actingAs($user)
            ->post(route('core.seguranca.tokens.store'), $this->dadosDeEmissao($user))
            ->assertOk()
            ->assertSee('Token de API emitido');

        $plano = $resposta->viewData('token');
        $this->assertIsString($plano);

        [$id, $segredo] = explode('|', $plano, 2);
        $token = $user->tokens()->latest('id')->firstOrFail();

        $this->assertSame('Aplicação móvel', $token->name);
        $this->assertSame((string) $token->id, $id);
        $this->assertSame(hash('sha256', $segredo), $token->token);
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->isFuture());

        $this->actingAs($user)
            ->get(route('core.seguranca.tokens.index'))
            ->assertOk()
            ->assertSee('Aplicação móvel')
            ->assertDontSee($plano);
    }

    public function test_emissao_exige_palavra_passe_e_codigo_validos(): void
    {
        $user = $this->utilizador('650000003', 'tokens-web-3@example.test');
        $this->ativarDoisFatores($user);

        $this->actingAs($user)
            ->post(route('core.seguranca.tokens.store'), $this->dadosDeEmissao($user, ['password' => 'errada-errada']))
            ->assertSessionHasErrors('password');

        $this->actingAs($user)
            ->post(route('core.seguranca.tokens.store'), $this->dadosDeEmissao($user, ['codigo' => '000000']))
            ->assertSessionHasErrors('codigo');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_so_revoga_tokens_da_propria_conta(): void
    {
        $a = $this->utilizador('650000004', 'tokens-web-4a@example.test');
        $b = $this->utilizador('650000005', 'tokens-web-4b@example.test');
        $tokenA = $a->createToken('A')->accessToken;
        $tokenB = $b->createToken('B')->accessToken;

        $this->actingAs($a)
            ->delete(route('core.seguranca.tokens.destroy', $tokenB->id))
            ->assertNotFound();

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenB->id]);

        $this->actingAs($a)
            ->delete(route('core.seguranca.tokens.destroy', $tokenA->id))
            ->assertRedirect(route('core.seguranca.tokens.index'));

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenA->id]);
    }

    public function test_revogar_todos_so_afeta_a_propria_conta(): void
    {
        $a = $this->utilizador('650000006', 'tokens-web-5a@example.test');
        $b = $this->utilizador('650000007', 'tokens-web-5b@example.test');
        $a->createToken('um');
        $a->createToken('dois');
        $b->createToken('outro');

        $this->actingAs($a)
            ->delete(route('core.seguranca.tokens.destroy-all'))
            ->assertRedirect(route('core.seguranca.tokens.index'));

        $this->assertSame(0, $a->tokens()->count());
        $this->assertSame(1, $b->tokens()->count());
    }
}
