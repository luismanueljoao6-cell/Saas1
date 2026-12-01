<?php

namespace Modules\Atelier\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Atelier\Services\Notificacoes\DadosNotificacaoCliente;
use Modules\Atelier\Services\Notificacoes\NotificadorClienteService;
use Modules\Core\Models\NotificationAttempt;
use Modules\Core\Models\NotificationOutbox;
use Modules\Core\Models\User;
use Modules\Core\Services\RegistoEmpresaService;
use Modules\Core\Services\TenantManager;
use Modules\Faturacao\Models\Cliente;
use Tests\TestCase;

class DadosNotificacaoClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_identifica_notificacoes_do_cliente_por_cliente_id_e_empresa(): void
    {
        $admin = $this->registarAtelier('500008101');
        $cliente = $this->cliente((int) $admin->empresa_id);
        $outbox = $this->outbox((int) $admin->empresa_id, [
            'purpose' => 'atelier_prova_lembrete',
            'cliente_id' => $cliente->id,
            'prova_id' => 987,
        ]);

        $ids = app(DadosNotificacaoCliente::class)->ids(
            (int) $admin->empresa_id,
            (int) $cliente->id,
            collect(),
            collect(),
        );

        $this->assertSame([$outbox->id], $ids);
    }

    public function test_identifica_lembrete_historico_pelo_id_da_prova_sem_cliente_id_no_payload(): void
    {
        $admin = $this->registarAtelier('500008105');
        $empresaId = (int) $admin->empresa_id;
        $cliente = $this->cliente($empresaId);

        $pedidoId = DB::table('atelier_pedidos')->insertGetId([
            'empresa_id' => $empresaId,
            'cliente_id' => $cliente->id,
            'tipo_servico' => 'confecao_medida',
            'descricao' => 'Pedido de teste',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $provaId = DB::table('atelier_provas')->insertGetId([
            'empresa_id' => $empresaId,
            'pedido_id' => $pedidoId,
            'tipo' => 'primeira',
            'data_hora_agendada' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $outbox = $this->outbox($empresaId, [
            'purpose' => 'atelier_prova_lembrete',
            'prova_id' => $provaId,
            'agendamento' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        $ids = app(DadosNotificacaoCliente::class)->ids(
            $empresaId,
            (int) $cliente->id,
            collect([$pedidoId]),
            collect(),
        );

        $this->assertSame([$outbox->id], $ids);
    }

    public function test_nao_identifica_notificacao_de_outra_empresa_mesmo_com_cliente_id_no_payload(): void
    {
        $adminA = $this->registarAtelier('500008111');
        $adminB = $this->registarAtelier('500008112');
        $cliente = $this->cliente((int) $adminA->empresa_id);

        $propria = $this->outbox((int) $adminA->empresa_id, ['cliente_id' => $cliente->id]);
        $alheia = $this->outbox((int) $adminB->empresa_id, ['cliente_id' => $cliente->id]);

        $ids = app(DadosNotificacaoCliente::class)->ids(
            (int) $adminA->empresa_id,
            (int) $cliente->id,
            collect(),
            collect(),
        );

        $this->assertSame([$propria->id], $ids);
        $this->assertNotContains($alheia->id, $ids);
    }

    public function test_eliminacao_aborta_sem_apagar_quando_a_notificacao_esta_em_processamento(): void
    {
        $admin = $this->registarAtelier('500008121');
        $cliente = $this->cliente((int) $admin->empresa_id);
        $outbox = $this->outbox((int) $admin->empresa_id, ['cliente_id' => $cliente->id], NotificationOutbox::STATUS_PROCESSING);

        $codigo = Artisan::call('atelier:eliminar-dados-cliente', [
            'empresa' => $admin->empresa_id,
            'cliente' => $cliente->id,
            '--force' => true,
        ]);

        $this->assertSame(1, $codigo);
        $this->assertNotNull(NotificationOutbox::withoutGlobalScopes()->find($outbox->id));
    }

    public function test_eliminacao_remove_outbox_e_tentativas_sem_afetar_outra_empresa(): void
    {
        $adminA = $this->registarAtelier('500008131');
        $adminB = $this->registarAtelier('500008132');
        $clienteA = $this->cliente((int) $adminA->empresa_id);
        $clienteB = $this->cliente((int) $adminB->empresa_id);

        $outboxA = $this->outbox((int) $adminA->empresa_id, ['cliente_id' => $clienteA->id]);
        $outboxB = $this->outbox((int) $adminB->empresa_id, ['cliente_id' => $clienteB->id]);

        $tentativa = NotificationAttempt::withoutGlobalScopes()->create([
            'empresa_id' => $adminA->empresa_id,
            'notification_outbox_id' => $outboxA->id,
            'attempt_number' => 1,
            'status' => 'accepted',
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $codigo = Artisan::call('atelier:eliminar-dados-cliente', [
            'empresa' => $adminA->empresa_id,
            'cliente' => $clienteA->id,
            '--force' => true,
        ]);

        $this->assertSame(0, $codigo, Artisan::output());
        $this->assertNull(NotificationOutbox::withoutGlobalScopes()->find($outboxA->id));
        $this->assertNull(NotificationAttempt::withoutGlobalScopes()->find($tentativa->id));
        $this->assertNotNull(NotificationOutbox::withoutGlobalScopes()->find($outboxB->id));
        $this->assertDatabaseHas('atelier_notificacoes_bloqueios', [
            'empresa_id' => $adminA->empresa_id,
            'cliente_id' => $clienteA->id,
            'motivo' => 'dados_cliente_eliminados',
        ]);

        try {
            app(NotificadorClienteService::class)->enfileirarViaOutbox(
                $clienteA,
                'whatsapp',
                'Não deve ser enviado',
                'teste-bloqueio-pos-eliminacao',
            );
            $bloqueioAplicado = false;
        } catch (\RuntimeException $exception) {
            $bloqueioAplicado = str_contains($exception->getMessage(), 'bloqueadas após eliminação');
        }

        $this->assertTrue($bloqueioAplicado, 'O cliente não pode receber novas notificações após a eliminação.');

        $reativacao = Artisan::call('atelier:reativar-notificacoes-cliente', [
            'empresa' => $adminA->empresa_id,
            'cliente' => $clienteA->id,
            '--force' => true,
        ]);

        $this->assertSame(0, $reativacao, Artisan::output());
        $this->assertDatabaseMissing('atelier_notificacoes_bloqueios', [
            'empresa_id' => $adminA->empresa_id,
            'cliente_id' => $clienteA->id,
        ]);

        app(TenantManager::class)->comEmpresa((int) $adminA->empresa_id, function () use ($clienteA): void {
            app(NotificadorClienteService::class)->enfileirarViaOutbox(
                $clienteA,
                'whatsapp',
                'Notificações reativadas explicitamente',
                'teste-reativacao-explicita',
            );
        });
    }

    public function test_exportacao_inclui_destinatario_payload_e_historico_de_tentativas(): void
    {
        $admin = $this->registarAtelier('500008141');
        $cliente = $this->cliente((int) $admin->empresa_id);
        $outbox = $this->outbox((int) $admin->empresa_id, [
            'cliente_id' => $cliente->id,
            'message' => 'Mensagem privada de teste',
        ]);
        NotificationAttempt::withoutGlobalScopes()->create([
            'empresa_id' => $admin->empresa_id,
            'notification_outbox_id' => $outbox->id,
            'attempt_number' => 1,
            'status' => 'accepted',
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $codigo = Artisan::call('atelier:exportar-dados-cliente', [
            'empresa' => $admin->empresa_id,
            'cliente' => $cliente->id,
        ]);

        $dados = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $codigo);
        $this->assertCount(1, $dados['notificacoes']);
        $this->assertSame('244923456781', $dados['notificacoes'][0]['destinatario']);
        $this->assertSame('Mensagem privada de teste', $dados['notificacoes'][0]['conteudo']['message']);
        $this->assertCount(1, $dados['notificacoes'][0]['tentativas_historico']);
    }

    private function registarAtelier(string $nif): User
    {
        $admin = app(RegistoEmpresaService::class)->registar(
            ['nome_comercial' => 'Atelier '.$nif, 'nif' => $nif],
            ['name' => 'Admin '.$nif, 'email' => "admin{$nif}@example.test", 'password' => 'Senha-segura-123'],
            ['atelier'],
        );

        app(TenantManager::class)->clear();

        return $admin;
    }

    private function cliente(int $empresaId): Cliente
    {
        return Cliente::create([
            'empresa_id' => $empresaId,
            'nome' => 'Cliente teste',
            'telefone' => '923456781',
        ]);
    }

    private function outbox(int $empresaId, array $payload, string $status = NotificationOutbox::STATUS_PENDING): NotificationOutbox
    {
        return NotificationOutbox::withoutGlobalScopes()->create([
            'empresa_id' => $empresaId,
            'idempotency_key' => 'teste-dados-cliente-'.Str::uuid(),
            'channel' => 'atelier.whatsapp',
            'recipient' => '244923456781',
            'payload' => array_merge(['message' => 'Mensagem teste'], $payload),
            'status' => $status,
            'max_attempts' => 5,
            'available_at' => now(),
        ]);
    }
}
