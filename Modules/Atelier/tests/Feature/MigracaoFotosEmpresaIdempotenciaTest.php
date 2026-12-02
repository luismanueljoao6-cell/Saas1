<?php

namespace Modules\Atelier\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Atelier\Models\Pedido;
use Modules\Core\Models\Empresa;
use Modules\Core\Services\TenantManager;
use Modules\Faturacao\Models\Cliente;
use Tests\TestCase;

class MigracaoFotosEmpresaIdempotenciaTest extends TestCase
{
    use RefreshDatabase;

    public function test_migracao_e_idempotente_e_separa_o_mesmo_nome_de_ficheiro_por_empresa(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresaA = $this->criarEmpresaComPedido('Atelier Migracao Idempotente A', '400009921');
        $empresaB = $this->criarEmpresaComPedido('Atelier Migracao Idempotente B', '400009922');

        $caminhoLegado = 'atelier/pedidos/referencia-comum.jpg';
        $conteudo = 'fotografia legada partilhada no nome, nao no destino';

        DB::table('atelier_pedido_fotos')->insert([
            [
                'pedido_id' => $empresaA['pedido']->id,
                'caminho' => $caminhoLegado,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'pedido_id' => $empresaB['pedido']->id,
                'caminho' => $caminhoLegado,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Storage::disk('public')->put($caminhoLegado, $conteudo);

        $migracao = require base_path('Modules/Atelier/database/migrations/2026_12_01_000001_atelier_isolar_fotos_por_empresa.php');

        $migracao->up();
        $limpeza = require base_path('Modules/Atelier/database/migrations/2026_12_02_000001_remover_fotos_legadas_publicas.php');
        $limpeza->up();

        $destinoA = 'atelier/empresas/'.$empresaA['empresa']->id.'/pedidos/'.$caminhoLegado;
        $destinoB = 'atelier/empresas/'.$empresaB['empresa']->id.'/pedidos/'.$caminhoLegado;

        $this->assertNotSame($destinoA, $destinoB);
        $this->assertSame($destinoA, DB::table('atelier_pedido_fotos')->where('pedido_id', $empresaA['pedido']->id)->value('caminho'));
        $this->assertSame($destinoB, DB::table('atelier_pedido_fotos')->where('pedido_id', $empresaB['pedido']->id)->value('caminho'));
        Storage::disk('local')->assertExists($destinoA);
        Storage::disk('local')->assertExists($destinoB);
        $this->assertSame($conteudo, Storage::disk('local')->get($destinoA));
        $this->assertSame($conteudo, Storage::disk('local')->get($destinoB));
        Storage::disk('public')->assertMissing($caminhoLegado);

        // Repetir ambas as migrações mantém os destinos e a área pública limpa.
        $migracao->up();
        $limpeza->up();

        $this->assertSame($destinoA, DB::table('atelier_pedido_fotos')->where('pedido_id', $empresaA['pedido']->id)->value('caminho'));
        $this->assertSame($destinoB, DB::table('atelier_pedido_fotos')->where('pedido_id', $empresaB['pedido']->id)->value('caminho'));
        Storage::disk('local')->assertExists($destinoA);
        Storage::disk('local')->assertExists($destinoB);
        Storage::disk('public')->assertMissing($caminhoLegado);
    }

    /**
     * @return array{empresa: Empresa, pedido: Pedido}
     */
    private function criarEmpresaComPedido(string $nome, string $nif): array
    {
        $empresa = Empresa::create([
            'nome_comercial' => $nome,
            'nif' => $nif,
        ]);

        app(TenantManager::class)->set($empresa->id);

        $cliente = Cliente::create([
            'empresa_id' => $empresa->id,
            'nome' => 'Cliente de teste',
        ]);

        $pedido = Pedido::create([
            'cliente_id' => $cliente->id,
            'tipo_servico' => 'confecao_medida',
            'descricao' => 'Pedido para teste de migração idempotente',
            'valor_orcamento' => 10000,
            'taxa_iva_aplicada' => 14,
        ]);

        return ['empresa' => $empresa, 'pedido' => $pedido];
    }
}
