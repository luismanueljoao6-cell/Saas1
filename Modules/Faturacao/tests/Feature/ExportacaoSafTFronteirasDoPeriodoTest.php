<?php

namespace Modules\Faturacao\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Core\Models\Empresa;
use Modules\Core\Services\TenantManager;
use Modules\Faturacao\Models\Cliente;
use Modules\Faturacao\Services\FaturaService;
use Modules\Faturacao\Services\SafTExportService;
use Tests\TestCase;

/**
 * O filtro do período do SAF-T não pode depender da hora a que o documento
 * foi gravado: com a data_emissao guardada com hora (SQLite), um documento do
 * último dia do período ficava de fora. O relógio é fixo, por isso estes testes
 * não dependem do dia em que correm.
 */
class ExportacaoSafTFronteirasDoPeriodoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Chave de assinatura só para este processo de teste (como no ExportacaoSafTTest).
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

    /** Emite uma fatura "agora" e devolve o NumberOfEntries das SalesInvoices do período de novembro. */
    protected function entradasDeNovembro(string $agora): int
    {
        Carbon::setTestNow($agora);

        $empresa = Empresa::create(['nome_comercial' => 'Empresa SAF-T', 'nif' => '400000002']);
        $cliente = Cliente::create(['empresa_id' => $empresa->id, 'nome' => 'Cliente SAF-T', 'nif' => null]);

        app(FaturaService::class)->emitir(
            app(FaturaService::class)->criarRascunho($empresa, $cliente, [
                ['descricao' => 'Serviço', 'quantidade' => 1, 'preco_unitario' => 5000, 'taxa_iva' => 14],
            ])
        );

        $xml = app(TenantManager::class)->semTenant(fn () => app(SafTExportService::class)->gerar(
            $empresa,
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-30'),
        ));

        $this->assertSame(1, preg_match('/<NumberOfEntries>(\d+)<\/NumberOfEntries>/', $xml, $m));

        return (int) $m[1];
    }

    public function test_documento_emitido_no_ultimo_dia_do_periodo_entra(): void
    {
        $this->assertSame(1, $this->entradasDeNovembro('2026-11-30 15:30:00'));
    }

    public function test_documento_emitido_no_primeiro_dia_do_periodo_entra(): void
    {
        $this->assertSame(1, $this->entradasDeNovembro('2026-11-01 08:00:00'));
    }

    public function test_documento_emitido_no_dia_seguinte_ao_periodo_fica_de_fora(): void
    {
        $this->assertSame(0, $this->entradasDeNovembro('2026-12-01 09:00:00'));
    }

    public function test_documento_emitido_no_dia_anterior_ao_periodo_fica_de_fora(): void
    {
        $this->assertSame(0, $this->entradasDeNovembro('2026-10-31 23:30:00'));
    }
}
