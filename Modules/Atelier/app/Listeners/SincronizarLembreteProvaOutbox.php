<?php

namespace Modules\Atelier\Listeners;

use Modules\Atelier\Models\Prova;
use Modules\Core\Events\NotificationStateChanged;
use Modules\Core\Models\NotificationOutbox;
use Modules\Core\Services\TenantManager;

class SincronizarLembreteProvaOutbox
{
    public function __construct(private readonly TenantManager $tenantManager) {}

    public function handle(NotificationStateChanged $event): void
    {
        if (! in_array($event->status, [
            NotificationOutbox::STATUS_ACCEPTED,
            NotificationOutbox::STATUS_DELIVERED,
            NotificationOutbox::STATUS_READ,
        ], true)) {
            return;
        }

        $this->tenantManager->comEmpresa($event->empresaId, function () use ($event): void {
            $outbox = NotificationOutbox::query()
                ->whereKey($event->notificationId)
                ->where('empresa_id', $event->empresaId)
                ->whereIn('channel', ['atelier.mail', 'atelier.whatsapp', 'atelier.sms'])
                ->first();

            if (! $outbox || ($outbox->payload['purpose'] ?? null) !== 'atelier_prova_lembrete') {
                return;
            }

            $provaId = filter_var($outbox->payload['prova_id'] ?? null, FILTER_VALIDATE_INT);
            $agendamento = $outbox->payload['agendamento'] ?? null;

            if (! $provaId || ! is_string($agendamento)) {
                return;
            }

            $prova = Prova::query()
                ->where('empresa_id', $event->empresaId)
                ->whereKey($provaId)
                ->whereNull('lembrete_enviado_em')
                ->first();

            if (! $prova || $prova->data_hora_agendada->format('Y-m-d H:i:s') !== $agendamento) {
                return;
            }

            $prova->update(['lembrete_enviado_em' => now()]);
        });
    }
}
