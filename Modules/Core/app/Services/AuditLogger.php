<?php

namespace Modules\Core\Services;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Core\Contracts\AuditLoggerInterface;

/** Adaptador do Spatie Activitylog, sem expor o pacote aos módulos consumidores. */
class AuditLogger implements AuditLoggerInterface
{
    /**
     * Chaves que nunca devem ser persistidas no histórico de auditoria.
     * A filtragem é recursiva para abranger estruturas aninhadas.
     */
    private const CHAVES_SENSIVEIS = [
        'password',
        'password_confirmation',
        'token',
        'access_token',
        'refresh_token',
        'api_key',
        'secret',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'recovery_code',
        'authorization',
        'cookie',
        'session',
        'credential',
        'credentials',
        'nif',
        'email',
        'telefone',
        'phone',
        'morada',
        'address',
    ];

    public function record(
        string $description,
        array $properties = [],
        ?Model $subject = null,
        ?Model $causer = null,
        string $logName = 'core',
    ): void {
        if (trim($description) === '') {
            throw new InvalidArgumentException('A descrição do evento de auditoria é obrigatória.');
        }

        if (! preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $logName)) {
            throw new InvalidArgumentException('O nome do registo de auditoria é inválido.');
        }

        // A empresa e o escopo são definidos pelo modelo central, nunca por payload.
        unset($properties['empresa_id'], $properties['escopo']);

        $logger = activity($logName)->withProperties($this->filtrarPropriedades($properties));

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($causer !== null) {
            $logger->causedBy($causer);
        }

        $logger->log($description);
    }

    /**
     * @param  array<string|int, mixed>  $properties
     * @return array<string|int, mixed>
     */
    private function filtrarPropriedades(array $properties): array
    {
        $resultado = [];

        foreach ($properties as $chave => $valor) {
            if (is_string($chave) && in_array(strtolower($chave), self::CHAVES_SENSIVEIS, true)) {
                continue;
            }

            $resultado[$chave] = is_array($valor)
                ? $this->filtrarPropriedades($valor)
                : $valor;
        }

        return $resultado;
    }
}
