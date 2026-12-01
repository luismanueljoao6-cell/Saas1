<?php

namespace Modules\Atelier\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Atelier\Models\Campanha;
use Modules\Atelier\Models\CampanhaEnvio;
use Modules\Core\Events\NotificationStateChanged;
use Modules\Core\Models\NotificationOutbox;
use Modules\Core\Services\TenantManager;

class SincronizarEstadoCampanhaOutbox
{
    public function __construct(private readonly TenantManager $tenantManager) {}

    public function handle(NotificationStateChanged $event): void
    {
        $estado = match ($event->status) {
            NotificationOutbox::STATUS_ACCEPTED => CampanhaEnvio::ESTADO_ACEITE,
            NotificationOutbox::STATUS_FAILED,
            NotificationOutbox::STATUS_DEAD_LETTER => CampanhaEnvio::ESTADO_FALHOU,
            NotificationOutbox::STATUS_UNKNOWN_RESULT => CampanhaEnvio::ESTADO_INCERTO,
            default => null,
        };

        if ($estado === null) {
            return;
        }

        $this->tenantManager->comEmpresa($event->empresaId, function () use ($event, $estado): void {
            DB::transaction(function () use ($event, $estado): void {
                $outbox = NotificationOutbox::query()
                    ->whereKey($event->notificationId)
                    ->where('empresa_id', $event->empresaId)
                    ->whereIn('channel', ['atelier.mail', 'atelier.whatsapp', 'atelier.sms'])
                    ->first();

                if (! $outbox || $outbox->status !== $event->status) {
                    return;
                }

                $envio = CampanhaEnvio::query()
                    ->where('notification_outbox_id', $event->notificationId)
                    ->whereHas('campanha', fn ($query) => $query->where('empresa_id', $event->empresaId))
                    ->lockForUpdate()
                    ->first();

                if (! $envio) {
                    return;
                }

                $campanha = Campanha::query()
                    ->whereKey($envio->campanha_id)
                    ->where('empresa_id', $event->empresaId)
                    ->lockForUpdate()
                    ->first();

                if (! $campanha) {
                    return;
                }

                if ($envio->estado !== CampanhaEnvio::ESTADO_ENVIADO) {
                    $envio->update([
                        'estado' => $estado,
                        'erro' => match ($estado) {
                            CampanhaEnvio::ESTADO_FALHOU => $outbox->last_error ?: 'O transporte não aceitou a notificação após as tentativas disponíveis.',
                            CampanhaEnvio::ESTADO_INCERTO => CampanhaEnvio::ERRO_INCERTO,
                            default => null,
                        },
                    ]);
                }

                if ($campanha->estado !== 'em_processamento') {
                    return;
                }

                $temPendente = $campanha->envios()
                    ->whereIn('estado', [CampanhaEnvio::ESTADO_PENDENTE, CampanhaEnvio::ESTADO_INCERTO])
                    ->exists();

                if ($temPendente) {
                    return;
                }

                $temFalha = $campanha->envios()
                    ->where('estado', CampanhaEnvio::ESTADO_FALHOU)
                    ->exists();

                $campanha->update([
                    'estado' => $temFalha ? 'concluida_com_falhas' : 'enviada',
                    'enviada_em' => $campanha->enviada_em ?? now(),
                ]);
            }, 3);
        });
    }
}
