<?php

namespace Modules\Atelier\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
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

    public function test_isolamento_e_limpeza_confirmada_sao_idempotentes_por_empresa(): void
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
        Storage::disk('public')->assertExists($caminhoLegado);
        $this->assertSame(0, Artisan::call('atelier:fotos-legadas-limpar'));
        Storage::disk('public')->assertExists($caminhoLegado);
        $this->assertSame(0, Artisan::call('atelier:fotos-legadas-limpar', ['--confirmar' => true]));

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
        Storage::disk('local')->assertMissing('atelier/legado-sem-referencia/'.$caminhoLegado);

        // Repetir ambas as operações mantém os destinos e a área pública limpa.
        $migracao->up();
        $this->assertSame(0, Artisan::call('atelier:fotos-legadas-limpar', ['--confirmar' => true]));

        $this->assertSame($destinoA, DB::table('atelier_pedido_fotos')->where('pedido_id', $empresaA['pedido']->id)->value('caminho'));
        $this->assertSame($destinoB, DB::table('atelier_pedido_fotos')->where('pedido_id', $empresaB['pedido']->id)->value('caminho'));
        Storage::disk('local')->assertExists($destinoA);
        Storage::disk('local')->assertExists($destinoB);
        Storage::disk('public')->assertMissing($caminhoLegado);
    }

    public function test_ficheiros_publicos_sem_registo_sao_preservados_em_quarentena_privada(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $caminho = 'atelier/pedidos/foto-sem-registo.jpg';
        $conteudo = 'fotografia sem registo associado';
        Storage::disk('public')->put($caminho, $conteudo);

        $this->assertSame(0, Artisan::call('atelier:fotos-legadas-limpar'));
        Storage::disk('public')->assertExists($caminho);
        $this->assertSame(0, Artisan::call('atelier:fotos-legadas-limpar', ['--confirmar' => true]));

        $quarentena = 'atelier/legado-sem-referencia/'.$caminho;
        Storage::disk('local')->assertExists($quarentena);
        Storage::disk('public')->assertMissing($caminho);
        $this->assertSame($conteudo, Storage::disk('local')->get($quarentena));

        // A segunda execução não duplica nem perde o arquivo preservado.
        $this->assertSame(0, Artisan::call('atelier:fotos-legadas-limpar', ['--confirmar' => true]));
        $this->assertSame($conteudo, Storage::disk('local')->get($quarentena));
    }

    public function test_limpeza_nao_remove_original_quando_checksum_privado_nao_corresponde(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresa = $this->criarEmpresaComPedido('Atelier Limpeza Inconsistente', '400009923');
        $origem = 'atelier/pedidos/foto-inconsistente.jpg';
        $destino = 'atelier/empresas/'.$empresa['empresa']->id.'/pedidos/'.$origem;

        DB::table('atelier_pedido_fotos')->insert([
            'pedido_id' => $empresa['pedido']->id,
            'caminho' => $destino,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Storage::disk('public')->put($origem, 'original');
        Storage::disk('local')->put($destino, 'copia diferente');

        $this->assertSame(1, Artisan::call('atelier:fotos-legadas-limpar', ['--confirmar' => true]));
        $this->assertStringContainsString('Checksum divergente', Artisan::output());

        Storage::disk('public')->assertExists($origem);
        Storage::disk('local')->assertExists($destino);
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
