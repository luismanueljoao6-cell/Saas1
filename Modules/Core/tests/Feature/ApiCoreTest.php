<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Tests\TestCase;

class ApiCoreTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<int|string> */
    private array $idsComLimiteApi = [];

    protected function tearDown(): void
    {
        foreach ($this->idsComLimiteApi as $utilizadorId) {
            $this->limparChave('u|'.$utilizadorId);
        }

        // Limpa também a chave de fallback por IP, caso algum teste anterior
        // tenha executado o limitador antes da autenticação.
        $this->limparChave('ip|127.0.0.1');

        Carbon::setTestNow();

        parent::tearDown();
    }

    private function limparChave(string $chave): void
    {
        // Compatível com o hashing padrão do middleware e com configuração sem hash.
        RateLimiter::clear(md5('api'.$chave));
        RateLimiter::clear('api:'.$chave);
    }

    /**
     * Cada pedido HTTP real tem um ciclo de autenticação próprio. Nos testes,
     * o container é reutilizado entre pedidos; limpar os guards evita que o
     * RequestGuard do Sanctum reutilize o utilizador do pedido anterior.
     */
    private function getJsonComToken(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/core/empresa');
    }

    /** @return array{0: Empresa, 1: User} */
    protected function utilizador(string $nif): array
    {
        $empresa = Empresa::create([
            'nome_comercial' => 'Empresa '.$nif,
            'nif' => $nif,
        ]);

        $utilizador = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$nif,
            'email' => 'u'.$nif.'@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        $this->idsComLimiteApi[] = $utilizador->getAuthIdentifier();

        return [$empresa, $utilizador];
    }

    public function test_sem_token_a_resposta_e_401_em_json(): void
    {
        $this->getJson('/api/core/empresa')->assertUnauthorized();
    }

    public function test_endpoint_v1_sem_token_responde_401_em_json(): void
    {
        $this->getJson('/api/v1/core/empresa')->assertUnauthorized();
    }

    public function test_endpoint_v1_devolve_resource_com_campos_explicitos_da_propria_empresa(): void
    {
        [$empresa, $utilizador] = $this->utilizador('630000008');
        $token = $utilizador->createToken('cliente-v1')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/core/empresa')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'nome_comercial',
                    'nif',
                    'estado_subscricao',
                    'subscricao_expira_em',
                ],
            ])
            ->assertJsonPath('data.id', $empresa->id)
            ->assertJsonPath('data.nif', '630000008')
            ->assertJsonMissingPath('data.configuracoes');
    }

    public function test_token_valido_devolve_so_a_propria_empresa(): void
    {
        [$empresaA, $a] = $this->utilizador('630000001');
        $this->utilizador('630000002');

        $this->withToken($a->createToken('teste')->plainTextToken)
            ->getJson('/api/core/empresa')
            ->assertOk()
            ->assertJsonPath('id', $empresaA->id);
    }

    public function test_os_tokens_levam_o_prefixo_configurado(): void
    {
        [, $a] = $this->utilizador('630000003');

        $token = $a->createToken('teste')->plainTextToken;

        $segredo = explode('|', $token, 2)[1] ?? '';

        $this->assertStringStartsWith('saas1_', $segredo);
    }

    public function test_a_configuracao_nao_invalida_tokens_existentes_por_idade(): void
    {
        $this->assertNull(config('sanctum.expiration'));

        [, $a] = $this->utilizador('630000004');
        $token = $a->createToken('legado')->plainTextToken;

        Carbon::setTestNow(now()->addDays(31));

        $this->getJsonComToken($token)->assertOk();
    }

    public function test_a_api_autenticada_tem_limite_de_pedidos_por_minuto(): void
    {
        [, $a] = $this->utilizador('630000005');
        $token = $a->createToken('teste')->plainTextToken;

        for ($i = 0; $i < 60; $i++) {
            $this->withToken($token)->getJson('/api/core/empresa')->assertOk();
        }

        $this->withToken($token)->getJson('/api/core/empresa')->assertStatus(429);
    }

    public function test_o_limite_e_independente_por_utilizador_mesmo_quando_partilham_o_ip(): void
    {
        [$empresaA, $a] = $this->utilizador('630000006');
        [$empresaB, $b] = $this->utilizador('630000007');
        $tokenA = $a->createToken('dispositivo-a')->plainTextToken;
        $tokenB = $b->createToken('dispositivo-b')->plainTextToken;

        // IP exclusivo deste teste, partilhado pelos dois utilizadores.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.23']);

        $this->getJsonComToken($tokenA)
            ->assertOk()
            ->assertJsonPath('id', $empresaA->id);
        $this->getJsonComToken($tokenB)
            ->assertOk()
            ->assertJsonPath('id', $empresaB->id);

        for ($i = 1; $i < 60; $i++) {
            $this->getJsonComToken($tokenA)->assertOk();
            $this->getJsonComToken($tokenB)->assertOk();
        }

        $this->getJsonComToken($tokenA)->assertStatus(429);
        $this->getJsonComToken($tokenB)->assertStatus(429);
    }
}
