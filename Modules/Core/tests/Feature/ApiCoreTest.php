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

    public function test_o_token_expira_ao_fim_da_validade_configurada(): void
    {
        [, $a] = $this->utilizador('630000004');
        $token = $a->createToken('teste')->plainTextToken;

        Carbon::setTestNow(now()->addDays(29));
        $this->withToken($token)->getJson('/api/core/empresa')->assertOk();

        Carbon::setTestNow(now()->addDays(2));
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/core/empresa')->assertUnauthorized();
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
        [, $a] = $this->utilizador('630000006');
        [, $b] = $this->utilizador('630000007');
        $tokenA = $a->createToken('dispositivo-a')->plainTextToken;
        $tokenB = $b->createToken('dispositivo-b')->plainTextToken;

        // IP exclusivo deste teste, partilhado pelos dois utilizadores, evita
        // colisões com contadores de outros testes que reutilizam o IP local.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.23']);

        for ($i = 0; $i < 60; $i++) {
            $this->withToken($tokenA)->getJson('/api/core/empresa')->assertOk();
            $this->withToken($tokenB)->getJson('/api/core/empresa')->assertOk();
        }

        $this->withToken($tokenA)->getJson('/api/core/empresa')->assertStatus(429);
        $this->withToken($tokenB)->getJson('/api/core/empresa')->assertStatus(429);
    }
}
