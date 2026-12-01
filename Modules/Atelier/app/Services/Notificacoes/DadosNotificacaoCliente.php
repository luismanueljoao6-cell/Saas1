<?php

namespace Modules\Atelier\Services\Notificacoes;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\NotificationOutbox;

/**
 * Identifica notificações do Atelier pertencentes a um cliente.
 *
 * Campanhas usam a relação explícita atelier_campanha_envios; lembretes
 * históricos usam prova_id no payload cifrado. Novos registos também guardam
 * cliente_id, evitando depender apenas da relação indireta.
 */
class DadosNotificacaoCliente
{
    /**
     * @param  Collection<int, int|string>  $pedidoIds
     * @param  Collection<int, int|string>  $campanhaIds
     * @return array<int, int>
     */
    public function ids(int $empresaId, int $clienteId, Collection $pedidoIds, Collection $campanhaIds): array
    {
        $provaIds = DB::table('atelier_provas')
            ->where('empresa_id', $empresaId)
            ->whereIn('pedido_id', $pedidoIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $provas = array_fill_keys($provaIds, true);
        $campanhas = array_fill_keys($campanhaIds->map(fn ($id): int => (int) $id)->all(), true);

        $ids = DB::table('atelier_campanha_envios')
            ->whereIn('campanha_id', $campanhaIds)
            ->where('cliente_id', $clienteId)
            ->whereNotNull('notification_outbox_id')
            ->pluck('notification_outbox_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        NotificationOutbox::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->whereIn('channel', ['atelier.mail', 'atelier.whatsapp', 'atelier.sms'])
            ->orderBy('id')
            ->chunkById(200, function (Collection $notificacoes) use ($clienteId, $provas, $campanhas, &$ids): void {
                foreach ($notificacoes as $notificacao) {
                    $payload = $notificacao->payload ?? [];
                    $pertenceAoCliente = (int) ($payload['cliente_id'] ?? 0) === $clienteId;
                    $lembreteHistorico = ($payload['purpose'] ?? null) === 'atelier_prova_lembrete'
                        && isset($provas[(int) ($payload['prova_id'] ?? 0)]);
                    $campanhaHistorica = ($payload['finalidade'] ?? null) === 'marketing'
                        && (int) ($payload['cliente_id'] ?? 0) === $clienteId
                        && isset($campanhas[(int) ($payload['campanha_id'] ?? 0)]);

                    if ($pertenceAoCliente || $lembreteHistorico || $campanhaHistorica) {
                        $ids[] = (int) $notificacao->id;
                    }
                }
            });

        return array_values(array_unique($ids));
    }
}
