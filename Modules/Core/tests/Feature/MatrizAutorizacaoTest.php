<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Modules\Core\Support\AutorizacaoMatriz;
use Tests\TestCase;

/**
 * A matriz mede a verificação declarada NA ROTA e a baseline impede regressões:
 * o número de rotas autenticadas sem `permission:`/`can:` só pode descer.
 */
class MatrizAutorizacaoTest extends TestCase
{
    protected function matriz(): AutorizacaoMatriz
    {
        return app(AutorizacaoMatriz::class);
    }

    /** @return array<string, array<string, mixed>> */
    protected function porChave(): array
    {
        $resultado = [];

        foreach ($this->matriz()->linhas() as $linha) {
            $resultado[$linha['chave']] = $linha;
        }

        return $resultado;
    }

    /** @return array<string, mixed>|null */
    protected function porNome(string $nome): ?array
    {
        foreach ($this->matriz()->linhas() as $linha) {
            if ($linha['nome'] === $nome) {
                return $linha;
            }
        }

        return null;
    }

    public function test_classifica_permissao_papel_papel_negativo_e_nenhuma(): void
    {
        Route::middleware(['auth', 'tenant', 'permission:t.ver'])->get('/_matriz/permissao', fn () => 'ok');
        Route::middleware(['auth', 'papel:Administrador'])->get('/_matriz/papel', fn () => 'ok');
        Route::middleware(['auth', 'papel.nao:Costureira'])->get('/_matriz/negativo', fn () => 'ok');
        Route::middleware(['auth'])->get('/_matriz/nenhuma', fn () => 'ok');
        Route::middleware(['auth:sanctum', 'can:t.gerir'])->post('/_matriz/api', fn () => 'ok');
        Route::middleware(['auth:sanctum', 'api.permissao:t.api'])->get('/_matriz/api-permissao', fn () => 'ok');

        $l = $this->porChave();

        $this->assertSame(AutorizacaoMatriz::PERMISSAO, $l['GET _matriz/permissao']['protecao']);
        $this->assertSame(AutorizacaoMatriz::PAPEL, $l['GET _matriz/papel']['protecao']);
        $this->assertSame(AutorizacaoMatriz::PAPEL_NEGATIVO, $l['GET _matriz/negativo']['protecao']);
        $this->assertSame(AutorizacaoMatriz::NENHUMA, $l['GET _matriz/nenhuma']['protecao']);
        $this->assertSame(AutorizacaoMatriz::PERMISSAO, $l['POST _matriz/api']['protecao']);
        $this->assertSame(AutorizacaoMatriz::PERMISSAO, $l['GET _matriz/api-permissao']['protecao']);
        $this->assertSame('permission:t.ver', $l['GET _matriz/permissao']['detalhe']);
        $this->assertSame('api.permissao:t.api', $l['GET _matriz/api-permissao']['detalhe']);
    }

    public function test_a_permissao_prevalece_sobre_o_papel(): void
    {
        Route::middleware(['auth', 'papel:Administrador', 'papel.nao:Costureira', 'permission:t.gerir'])
            ->get('/_matriz/ambas', fn () => 'ok');

        $linha = $this->porChave()['GET _matriz/ambas'];

        $this->assertSame(AutorizacaoMatriz::PERMISSAO, $linha['protecao']);
        $this->assertSame('permission:t.gerir', $linha['detalhe']);
    }

    public function test_rotas_sem_autenticacao_nao_entram_na_matriz(): void
    {
        Route::get('/_matriz/publica', fn () => 'ok');
        Route::middleware(['guest'])->get('/_matriz/convidado', fn () => 'ok');

        $l = $this->porChave();

        $this->assertArrayNotHasKey('GET _matriz/publica', $l);
        $this->assertArrayNotHasKey('GET _matriz/convidado', $l);
    }

    public function test_o_modulo_vem_do_controlador_ou_do_nome_da_rota(): void
    {
        $armazem = $this->porNome('armazem.index');
        $painel = $this->porNome('core.painel');
        $expirada = $this->porNome('core.subscricao.expirada'); // Route::view: o módulo vem do nome

        $this->assertNotNull($armazem);
        $this->assertNotNull($painel);
        $this->assertNotNull($expirada);
        $this->assertSame('armazem', $armazem['modulo']);
        $this->assertSame(AutorizacaoMatriz::PERMISSAO, $armazem['protecao']);
        $this->assertSame('core', $painel['modulo']);
        $this->assertSame('core', $expirada['modulo']);
    }

    public function test_o_resumo_soma_as_linhas(): void
    {
        $linhas = $this->matriz()->linhas();
        $resumo = AutorizacaoMatriz::resumo($linhas);

        $this->assertSame(count($linhas), array_sum(array_column($resumo, 'total')));

        foreach ($resumo as $contagens) {
            $this->assertSame(
                $contagens['total'],
                $contagens['permissao'] + $contagens['papel'] + $contagens['papel-negativo'] + $contagens['nenhuma'],
            );
        }
    }

    public function test_guardar_e_ler_a_baseline_sao_inversos(): void
    {
        $tmp = sys_get_temp_dir().'/autorizacao-baseline-'.uniqid().'.json';

        $this->matriz()->guardarBaseline($tmp);

        $this->assertSame($this->matriz()->semPermissao(), $this->matriz()->baseline($tmp));

        @unlink($tmp);
    }

    public function test_comando_lista_uma_rota_com_permissao_em_json(): void
    {
        $this->artisan('core:autorizacao-matriz', ['--formato' => 'json', '--modulo' => 'armazem'])
            ->expectsOutputToContain('permission:armazem.ver')
            ->assertExitCode(0);
    }

    public function test_comando_recusa_formato_desconhecido(): void
    {
        $this->artisan('core:autorizacao-matriz', ['--formato' => 'xml'])->assertExitCode(1);
    }

    public function test_as_rotas_sem_permissao_sao_exatamente_as_da_baseline(): void
    {
        $atual = $this->matriz()->semPermissao();
        $baseline = $this->matriz()->baseline();

        $novas = array_diff_key($atual, $baseline);
        $resolvidas = array_diff_key($baseline, $atual);
        $mudadas = [];

        foreach (array_intersect_key($atual, $baseline) as $chave => $classe) {
            if ($classe !== $baseline[$chave]) {
                $mudadas[$chave] = $baseline[$chave].' → '.$classe;
            }
        }

        $this->assertTrue(
            $novas === [] && $resolvidas === [] && $mudadas === [],
            $this->mensagem($novas, $resolvidas, $mudadas),
        );
    }

    /**
     * @param  array<string, string>  $novas
     * @param  array<string, string>  $resolvidas
     * @param  array<string, string>  $mudadas
     */
    protected function mensagem(array $novas, array $resolvidas, array $mudadas): string
    {
        $bloco = function (string $titulo, array $itens): string {
            if ($itens === []) {
                return '';
            }

            $linhas = [];

            foreach (array_slice($itens, 0, 15, true) as $chave => $valor) {
                $linhas[] = "  - {$chave} ({$valor})";
            }

            $mais = count($itens) > 15 ? "\n  … e mais ".(count($itens) - 15) : '';

            return "\n{$titulo}\n".implode("\n", $linhas).$mais;
        };

        return 'As rotas autenticadas sem permissão mudaram em relação à baseline.'
            .$bloco('NOVAS sem permissão (usa permission:/can:; se for mesmo de autoatendimento, justifica no PR):', $novas)
            .$bloco('JÁ COM PERMISSÃO ou removidas (saem da baseline):', $resolvidas)
            .$bloco('Classe alterada:', $mudadas)
            ."\nDepois de rever, atualiza a baseline: php artisan core:autorizacao-matriz --atualizar-baseline"
            .' (corre com APP_ENV=testing) e inclui o diff no PR.';
    }
}
