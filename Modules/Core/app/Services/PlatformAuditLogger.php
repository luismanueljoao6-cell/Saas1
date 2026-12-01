<?php

namespace Modules\Core\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Modules\Core\Models\Activity;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use WeakMap;

/**
 * Escrita exclusiva de eventos globais da plataforma.
 *
 * Eventos automáticos sem tenant continuam a ser "legado"; apenas este serviço
 * pode solicitar explicitamente o escopo "plataforma".
 */
class PlatformAuditLogger
{
    /** @var WeakMap<Activity, bool>|null */
    private static ?WeakMap $eventosAutorizados = null;

    /** Verificação de capacidade interna usada pelo modelo Activity. */
    public static function podeRegistar(Activity $activity): bool
    {
        return self::$eventosAutorizados !== null && isset(self::$eventosAutorizados[$activity]);
    }

    private static function autorizar(Activity $activity): void
    {
        self::$eventosAutorizados ??= new WeakMap;
        self::$eventosAutorizados[$activity] = true;
    }

    private static function revogar(Activity $activity): void
    {
        if (self::$eventosAutorizados !== null && isset(self::$eventosAutorizados[$activity])) {
            unset(self::$eventosAutorizados[$activity]);
        }
    }

    public function __construct(
        private readonly TenantManager $tenantManager,
        private readonly AuditPropertySanitizer $sanitizer,
    ) {}

    public function record(
        string $description,
        array $properties = [],
        ?Model $subject = null,
        ?User $causer = null,
        string $logName = 'plataforma',
    ): Activity {
        if (trim($description) === '') {
            throw new InvalidArgumentException('A descrição do evento de auditoria é obrigatória.');
        }

        if (! preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $logName)) {
            throw new InvalidArgumentException('O nome do registo de auditoria é inválido.');
        }

        $utilizadorAutenticado = Auth::user();

        // Sem utilizador autenticado só é permitido em comandos e workers internos,
        // nunca num pedido HTTP anónimo.
        if ($utilizadorAutenticado === null && ! app()->runningInConsole()) {
            throw new AccessDeniedHttpException('A escrita global exige contexto interno ou superadministrador.');
        }

        if ($utilizadorAutenticado !== null
            && (! $utilizadorAutenticado instanceof User
                || ! $utilizadorAutenticado->is_super_admin
                || $utilizadorAutenticado->empresa_id !== null)) {
            throw new AccessDeniedHttpException('Apenas a administração da plataforma pode registar eventos globais.');
        }

        $autor = $causer ?? $utilizadorAutenticado;

        if ($autor !== null
            && (! $autor->is_super_admin || $autor->empresa_id !== null)) {
            throw new AccessDeniedHttpException('O autor do evento global não é um superadministrador.');
        }

        if ($subject instanceof Empresa || ($subject !== null && $subject->getAttribute('empresa_id') !== null)) {
            throw new AccessDeniedHttpException('O assunto do evento global pertence a uma empresa.');
        }

        return $this->tenantManager->semTenant(function () use ($description, $properties, $subject, $autor, $logName): Activity {
            $activity = new Activity;
            $activity->forceFill([
                'log_name' => $logName,
                'description' => $description,
                'event' => null,
                'properties' => $this->sanitizer->sanitize($properties),
                'empresa_id' => null,
                'escopo' => 'plataforma',
            ]);

            if ($subject !== null) {
                $activity->subject()->associate($subject);
            }

            if ($autor !== null) {
                $activity->causer()->associate($autor);
            }

            // A capacidade é associada à instância exata; semTenant() sozinho
            // nunca concede autorização para criar eventos globais.
            self::autorizar($activity);

            try {
                $activity->save();
            } finally {
                self::revogar($activity);
            }

            return $activity;
        });
    }
}
