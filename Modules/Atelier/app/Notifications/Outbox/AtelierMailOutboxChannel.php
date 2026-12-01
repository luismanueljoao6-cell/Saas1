<?php

namespace Modules\Atelier\Notifications\Outbox;

use InvalidArgumentException;
use Illuminate\Support\Facades\Notification;
use Modules\Atelier\Notifications\ClienteAtelierNotification;
use Modules\Atelier\Notifications\Outbox\ConsentimentoNoEnvio;
use Modules\Core\Models\NotificationOutbox;
use Modules\Core\Notifications\Contracts\NotificationChannel;
use Modules\Core\Notifications\DTO\NotificationSendResult;
use Modules\Core\Notifications\Exceptions\ResultadoIndeterminadoException;
use Throwable;

final class AtelierMailOutboxChannel implements NotificationChannel
{
    public function identifier(): string
    {
        return 'atelier.mail';
    }

    public function send(NotificationOutbox $notification): NotificationSendResult
    {
        if (($recusa = app(ConsentimentoNoEnvio::class)->recusaSe($notification)) !== null) {
            return $recusa;
        }

        $subject = $notification->payload['subject'] ?? null;
        $message = $notification->payload['message'] ?? null;

        if (! is_string($subject) || trim($subject) === '' || ! is_string($message) || trim($message) === '') {
            throw new InvalidArgumentException('Payload.subject e payload.message são obrigatórios para e-mail.');
        }

        $link = $notification->payload['link_action'] ?? null;
        $label = $notification->payload['link_label'] ?? null;

        if ($link !== null && ! is_string($link)) {
            throw new InvalidArgumentException('Payload.link_action tem de ser texto.');
        }

        try {
            // O envio é síncrono dentro do worker da Outbox. O Core só marca
            // accepted depois de o transporte de e-mail regressar sem erro.
            Notification::sendNow(
                Notification::route('mail', (string) $notification->recipient),
                new ClienteAtelierNotification(
                    $subject,
                    $message,
                    $link,
                    is_string($label) ? $label : null,
                ),
            );
        } catch (Throwable $e) {
            // Uma falha de transporte pode acontecer depois de o servidor
            // aceitar a mensagem. Não repetir automaticamente por segurança.
            throw new ResultadoIndeterminadoException(
                'Resultado do envio de e-mail indeterminado: '.$e->getMessage(),
                0,
                $e,
            );
        }

        return NotificationSendResult::accepted('mail');
    }
}
