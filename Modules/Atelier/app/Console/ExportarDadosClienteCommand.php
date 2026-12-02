<?php

namespace Modules\Atelier\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Atelier\Services\Notificacoes\DadosNotificacaoCliente;
use Modules\Core\Models\NotificationAttempt;
use Modules\Core\Models\NotificationOutbox;

/**
 * Direito de acesso (Lei n.º 22/11): reúne, em JSON, os dados que o módulo
 * Atelier guarda sobre um cliente. Consulta direta por empresa+cliente
 * (corre na linha de comandos, sem tenant) — não altera nada.
 *
 *   php artisan atelier:exportar-dados-cliente {empresa_id} {cliente_id} > cliente.json
 */
class ExportarDadosClienteCommand extends Command
{
    protected $signature = 'atelier:exportar-dados-cliente {empresa : ID da empresa} {cliente : ID do cliente}';

    protected $description = 'Exporta em JSON os dados do Atelier sobre um cliente (direito de acesso).';

    public function handle(): int
    {
        $empresaId = (int) $this->argument('empresa');
        $clienteId = (int) $this->argument('cliente');

        $cliente = DB::table('clientes')->where('empresa_id', $empresaId)->where('id', $clienteId)->first();

        if (! $cliente) {
            $this->error('Cliente não encontrado nesta empresa.');

            return self::FAILURE;
        }

        $pedidos = DB::table('atelier_pedidos')
            ->where('empresa_id', $empresaId)
            ->where('cliente_id', $clienteId)
            ->get();

        $pedidoIds = $pedidos->pluck('id');

        $campanhaIds = DB::table('atelier_campanhas')
            ->where('empresa_id', $empresaId)
            ->pluck('id');

        $idsNotificacoes = app(DadosNotificacaoCliente::class)->ids(
            $empresaId,
            $clienteId,
            $pedidoIds,
            $campanhaIds,
        );

        $tentativasPorNotificacao = NotificationAttempt::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->whereIn('notification_outbox_id', $idsNotificacoes)
            ->orderBy('attempt_number')
            ->get()
            ->groupBy('notification_outbox_id');

        $notificacoes = NotificationOutbox::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->whereIn('id', $idsNotificacoes)
            ->orderBy('id')
            ->get()
            ->map(fn (NotificationOutbox $notificacao): array => [
                'id' => $notificacao->id,
                'uuid' => $notificacao->uuid,
                'canal' => $notificacao->channel,
                'fornecedor' => $notificacao->provider,
                'destinatario' => $notificacao->recipient,
                'conteudo' => $notificacao->payload,
                'estado' => $notificacao->status,
                'tentativas' => $notificacao->attempts,
                'limite_tentativas' => $notificacao->max_attempts,
                'id_mensagem_fornecedor' => $notificacao->provider_message_id,
                'resposta_fornecedor' => $notificacao->provider_response,
                'ultimo_erro' => $notificacao->last_error,
                'disponivel_em' => $notificacao->available_at?->toIso8601String(),
                'aceite_em' => $notificacao->accepted_at?->toIso8601String(),
                'entregue_em' => $notificacao->delivered_at?->toIso8601String(),
                'lido_em' => $notificacao->read_at?->toIso8601String(),
                'falhou_em' => $notificacao->failed_at?->toIso8601String(),
                'tentativas_historico' => ($tentativasPorNotificacao->get($notificacao->id) ?? collect())->map(fn ($tentativa): array => [
                    'numero' => $tentativa->attempt_number,
                    'estado' => $tentativa->status,
                    'fornecedor' => $tentativa->provider,
                    'id_mensagem_fornecedor' => $tentativa->provider_message_id,
                    'codigo_resposta' => $tentativa->response_code,
                    'codigo_erro' => $tentativa->error_code,
                    'mensagem_erro' => $tentativa->error_message,
                    'metadados' => $tentativa->metadata,
                    'iniciada_em' => $tentativa->started_at?->toIso8601String(),
                    'terminada_em' => $tentativa->finished_at?->toIso8601String(),
                ])->all(),
            ])->all();

        $dados = [
            'exportado_em' => now()->toIso8601String(),
            'cliente' => $cliente,
            'crm' => DB::table('atelier_clientes_crm')->where('empresa_id', $empresaId)->where('cliente_id', $clienteId)->get(),
            'medidas' => DB::table('atelier_medidas')->where('empresa_id', $empresaId)->where('cliente_id', $clienteId)->get(),
            'pedidos' => $pedidos,
            'fotos' => DB::table('atelier_pedido_fotos')->whereIn('pedido_id', $pedidoIds)->get(),
            'provas' => DB::table('atelier_provas')->whereIn('pedido_id', $pedidoIds)->get(),
            'envios_de_campanhas' => DB::table('atelier_campanha_envios')->where('cliente_id', $clienteId)->whereIn('campanha_id', $campanhaIds)->get(),
            'notificacoes' => $notificacoes,
        ];

        $this->line(json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
