<?php

namespace Modules\Atelier\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Modules\Atelier\Http\Controllers\Admin\FotoController;
use Modules\Atelier\Http\Controllers\Admin\PedidoController;
use Modules\Atelier\Models\Pedido;
use Modules\Atelier\Models\PedidoFoto;
use Modules\Atelier\Support\PapeisAtelier;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\TenantManager;
use Modules\Faturacao\Models\Cliente;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class IsolamentoFotosEmpresaTest extends TestCase
{
    use RefreshDatabase;

    public function test_foto_legada_partilhada_entre_empresas_nao_e_servida(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresaA = Empresa::create(['nome_comercial' => 'Atelier Foto A', 'nif' => '400009901']);
        $pedidoA = $this->criarPedido($empresaA);
        $fotoA = PedidoFoto::create([
            'pedido_id' => $pedidoA->id,
            'caminho' => 'atelier/pedidos/partilhada.jpg',
        ]);

        $empresaB = Empresa::create(['nome_comercial' => 'Atelier Foto B', 'nif' => '400009902']);
        $pedidoB = $this->criarPedido($empresaB);
        PedidoFoto::create([
            'pedido_id' => $pedidoB->id,
            'caminho' => 'atelier/pedidos/partilhada.jpg',
        ]);

        Storage::disk('public')->put('atelier/pedidos/partilhada.jpg', 'conteudo privado');

        app(TenantManager::class)->set($empresaA->id);

        $this->expectException(NotFoundHttpException::class);
        app(FotoController::class)->mostrar($this->requestComAdministrador(), (int) $fotoA->id);
    }

    public function test_foto_legada_exclusiva_da_empresa_continua_acessivel(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresa = Empresa::create(['nome_comercial' => 'Atelier Foto Legada', 'nif' => '400009903']);
        $pedido = $this->criarPedido($empresa);
        $foto = PedidoFoto::create([
            'pedido_id' => $pedido->id,
            'caminho' => 'atelier/pedidos/exclusiva.jpg',
        ]);
        Storage::disk('public')->put('atelier/pedidos/exclusiva.jpg', 'foto de teste');

        app(TenantManager::class)->set($empresa->id);

        $resposta = app(FotoController::class)->mostrar($this->requestComAdministrador(), (int) $foto->id);

        $this->assertSame(200, $resposta->getStatusCode());
        $diretivasCache = array_map('trim', explode(',', (string) $resposta->headers->get('Cache-Control')));

        $this->assertContains('private', $diretivasCache);
        $this->assertContains('max-age=3600', $diretivasCache);
    }

    public function test_caminho_com_traversal_e_rejeitado_mesmo_com_prefixo_da_empresa(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresa = Empresa::create(['nome_comercial' => 'Atelier Foto Traversal', 'nif' => '400009904']);
        $pedido = $this->criarPedido($empresa);
        $caminho = 'atelier/empresas/'.$empresa->id.'/pedidos/../../outro/segredo.jpg';
        $foto = PedidoFoto::create([
            'pedido_id' => $pedido->id,
            'caminho' => $caminho,
        ]);
        app(TenantManager::class)->set($empresa->id);

        $this->expectException(NotFoundHttpException::class);
        app(FotoController::class)->mostrar($this->requestComAdministrador(), (int) $foto->id);
    }

    public function test_migracao_isola_foto_e_comando_confirmado_remove_original_publico(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresa = Empresa::create(['nome_comercial' => 'Atelier Migracao A', 'nif' => '400009905']);
        $pedido = $this->criarPedido($empresa);
        $caminhoAntigo = 'atelier/pedidos/migracao-a.jpg';
        $conteudo = 'conteudo de fotografia de teste';
        PedidoFoto::create([
            'pedido_id' => $pedido->id,
            'caminho' => $caminhoAntigo,
        ]);
        Storage::disk('public')->put($caminhoAntigo, $conteudo);

        $migracao = require base_path('Modules/Atelier/database/migrations/2026_12_01_000001_atelier_isolar_fotos_por_empresa.php');
        $migracao->up();
        $migrationLimpeza = require base_path('Modules/Atelier/database/migrations/2026_12_02_000001_remover_fotos_legadas_publicas.php');
        $migrationLimpeza->up();
        Storage::disk('public')->assertExists($caminhoAntigo);
        $this->assertSame(0, Artisan::call('atelier:fotos-legadas-limpar'));
        Storage::disk('public')->assertExists($caminhoAntigo);
        $this->assertSame(0, Artisan::call('atelier:fotos-legadas-limpar', ['--confirmar' => true]));

        $novoCaminho = 'atelier/empresas/'.$empresa->id.'/pedidos/'.$caminhoAntigo;

        $this->assertSame($novoCaminho, PedidoFoto::query()->where('pedido_id', $pedido->id)->value('caminho'));
        Storage::disk('local')->assertExists($novoCaminho);
        Storage::disk('public')->assertMissing($caminhoAntigo);
        $this->assertSame($conteudo, Storage::disk('local')->get($novoCaminho));
        $this->assertSame(
            hash('sha256', $conteudo),
            hash('sha256', Storage::disk('local')->get($novoCaminho)),
        );
    }

    public function test_migracao_recusa_destino_existente_com_checksum_diferente_e_preserva_caminho_antigo(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresa = Empresa::create(['nome_comercial' => 'Atelier Migracao B', 'nif' => '400009906']);
        $pedido = $this->criarPedido($empresa);
        $caminhoAntigo = 'atelier/pedidos/migracao-b.jpg';
        PedidoFoto::create([
            'pedido_id' => $pedido->id,
            'caminho' => $caminhoAntigo,
        ]);
        Storage::disk('public')->put($caminhoAntigo, 'conteudo original');
        $novoCaminho = 'atelier/empresas/'.$empresa->id.'/pedidos/'.$caminhoAntigo;
        Storage::disk('local')->put($novoCaminho, 'conteudo incompleto');

        $migracao = require base_path('Modules/Atelier/database/migrations/2026_12_01_000001_atelier_isolar_fotos_por_empresa.php');

        try {
            $migracao->up();
            $this->fail('A migração devia rejeitar um destino com checksum diferente.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('não corresponde', $exception->getMessage());
        }

        $this->assertSame($caminhoAntigo, PedidoFoto::query()->where('pedido_id', $pedido->id)->value('caminho'));
        Storage::disk('public')->assertExists($caminhoAntigo);
    }

    public function test_migracao_rejeita_traversal_mesmo_quando_tem_prefixo_da_empresa(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresa = Empresa::create(['nome_comercial' => 'Atelier Migracao Traversal', 'nif' => '400009907']);
        $pedido = $this->criarPedido($empresa);
        PedidoFoto::create([
            'pedido_id' => $pedido->id,
            'caminho' => 'atelier/empresas/'.$empresa->id.'/pedidos/../../fora/segredo.jpg',
        ]);

        $migracao = require base_path('Modules/Atelier/database/migrations/2026_12_01_000001_atelier_isolar_fotos_por_empresa.php');

        $this->expectException(\RuntimeException::class);
        $migracao->up();
    }

    public function test_migracao_rejeita_caminho_novo_sem_ficheiro_privado(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $empresa = Empresa::create(['nome_comercial' => 'Atelier Migracao Orfa', 'nif' => '400009908']);
        $pedido = $this->criarPedido($empresa);
        PedidoFoto::create([
            'pedido_id' => $pedido->id,
            'caminho' => 'atelier/empresas/'.$empresa->id.'/pedidos/atelier/pedidos/foto-ausente.jpg',
        ]);

        $migracao = require base_path('Modules/Atelier/database/migrations/2026_12_01_000001_atelier_isolar_fotos_por_empresa.php');

        $this->expectException(\RuntimeException::class);
        $migracao->up();
    }

    public function test_administrador_pode_adicionar_fotos_a_um_pedido_existente(): void
    {
        Storage::fake('local');

        $empresa = Empresa::create(['nome_comercial' => 'Atelier Upload Fotos', 'nif' => '400009909']);
        $pedido = $this->criarPedido($empresa);
        app(TenantManager::class)->set($empresa->id);

        $request = Request::create(
            '/atelier/pedidos/'.$pedido->id.'/fotos',
            'POST',
            [],
            [],
            ['fotos' => [UploadedFile::fake()->createWithContent('referencia.jpg', base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAH/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAEFAqf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEDAQE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAECAQE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAY/Al//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAwE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAECAwE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAgE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAQE/AX//2Q=='))]],
        );
        $request->setUserResolver(fn () => $this->utilizadorAdministrador());

        $resposta = app(PedidoController::class)->adicionarFotos($request, (int) $pedido->id);

        $this->assertSame(302, $resposta->getStatusCode());
        $this->assertSame(1, $pedido->fotos()->count());

        $foto = $pedido->fotos()->firstOrFail();
        $this->assertStringStartsWith('atelier/empresas/'.$empresa->id.'/pedidos/', $foto->caminho);
        Storage::disk(PedidoFoto::DISCO)->assertExists($foto->caminho);
    }

    public function test_nao_e_possivel_adicionar_fotos_a_pedido_de_outra_empresa(): void
    {
        Storage::fake('local');

        $empresaA = Empresa::create(['nome_comercial' => 'Atelier Upload A', 'nif' => '400009910']);
        $pedidoA = $this->criarPedido($empresaA);

        $empresaB = Empresa::create(['nome_comercial' => 'Atelier Upload B', 'nif' => '400009911']);
        $this->criarPedido($empresaB);
        app(TenantManager::class)->set($empresaB->id);

        $request = Request::create(
            '/atelier/pedidos/'.$pedidoA->id.'/fotos',
            'POST',
            [],
            [],
            ['fotos' => [UploadedFile::fake()->createWithContent('outra-empresa.jpg', base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAH/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAEFAqf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEDAQE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAECAQE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAY/Al//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAwE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAECAwE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAgE/AX//xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAQE/AX//2Q=='))]],
        );
        $request->setUserResolver(fn () => $this->utilizadorAdministrador());

        $this->expectException(ModelNotFoundException::class);
        app(PedidoController::class)->adicionarFotos($request, (int) $pedidoA->id);
    }

    private function utilizadorAdministrador(): User
    {
        $empresaId = app(TenantManager::class)->id();
        app(PermissionRegistrar::class)->setPermissionsTeamId($empresaId);
        $this->assertNotNull($empresaId);

        PapeisAtelier::provisionar((int) $empresaId);
        app(PermissionRegistrar::class)->setPermissionsTeamId((int) $empresaId);

        $utilizador = User::create([
            'empresa_id' => $empresaId,
            'name' => 'Administrador de teste',
            'email' => 'admin@atelier.test',
            'password' => bcrypt('segredo123'),
            'ativo' => true,
        ]);

        $papel = Role::where('name', 'Administrador')
            ->where('empresa_id', $empresaId)
            ->firstOrFail();

        $utilizador->assignRole($papel);

        return $utilizador;
    }

    private function criarPedido(Empresa $empresa): Pedido
    {
        app(TenantManager::class)->set($empresa->id);

        $cliente = Cliente::create([
            'empresa_id' => $empresa->id,
            'nome' => 'Cliente de teste',
        ]);

        return Pedido::create([
            'cliente_id' => $cliente->id,
            'tipo_servico' => 'confecao_medida',
            'descricao' => 'Pedido para teste de isolamento de fotos',
            'valor_orcamento' => 10000,
            'taxa_iva_aplicada' => 14,
        ]);
    }

    private function requestComAdministrador(): Request
    {
        $request = Request::create('/atelier/pedidos/fotos/teste', 'GET');
        $request->setUserResolver(fn () => $this->utilizadorAdministrador());

        return $request;
    }
}
