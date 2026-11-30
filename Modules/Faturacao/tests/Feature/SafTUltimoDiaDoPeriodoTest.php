<?php

namespace Modules\Faturacao\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Core\Models\Empresa;
use Modules\Core\Services\TenantManager;
use Modules\Faturacao\Models\Cliente;
use Modules\Faturacao\Services\FaturaService;
use Modules\Faturacao\Services\SafTExportService;
use Modules\Faturacao\Services\SafTPreValidacao;
use Tests\TestCase;

/**
 * Os documentos do primeiro e do ÚLTIMO dia do período entram no SAF-T, seja
 * qual for a base de dados (em SQLite a data_emissao fica gravada com hora).
 */
class SafTUltimoDiaDoPeriodoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Emitir uma fatura exige chave privada de assinatura fiscal. No CI não
        // existe chave real, por isso geramos uma só para este processo de teste.
        $recurso = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($recurso, $chavePrivadaPem);

        $caminho = sys_get_temp_dir().'/faturacao-teste-'.uniqid().'.pem';
        file_put_contents($caminho, $chavePrivadaPem);

        config(['faturacao.chave_privada_path' => $caminho]);

        $this->beforeApplicationDestroyed(function () use ($caminho) {
            @unlink($caminho);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_documentos_do_primeiro_e_do_ultimo_dia_do_periodo_entram_no_saft(): void
    {
        $empresa = Empresa::create(['nome_comercial' => 'Empresa Ultimo Dia', 'nif' => '400000002']);
        $cliente = Cliente::create(['empresa_id' => $empresa->id, 'nome' => 'Cliente Ultimo Dia', 'nif' => null]);
        $faturas = app(FaturaService::class);

        foreach (['2026-11-01 08:00:00', '2026-11-30 22:30:00'] as $momento) {
            Carbon::setTestNow($momento);

            $faturas->emitir(
                $faturas->criarRascunho($empresa, $cliente, [
                    ['descricao' => 'Serviço', 'quantidade' => 1, 'preco_unitario' => 5000, 'taxa_iva' => 14],
                ])
            );
        }

        // O SAF-T gera-se depois de o período fechar.
        Carbon::setTestNow('2026-12-05 10:00:00');

        $xml = app(TenantManager::class)->semTenant(fn () => app(SafTExportService::class)->gerar(
            $empresa,
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-30'),
        ));

        $this->assertStringContainsString('<NumberOfEntries>2</NumberOfEntries>', $xml);

        // A regressão original estava na pré-validação: este assert falha com
        // whereBetween no SQLite quando a data do último dia contém hora.
        $erros = app(TenantManager::class)->semTenant(fn () => app(SafTPreValidacao::class)->validar(
            $empresa,
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-30'),
        ));

        $this->assertSame([], $erros);
    }
}
