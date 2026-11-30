<?php

namespace Modules\Core\Services;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Core\Contracts\AuditLoggerInterface;
use Modules\Core\Contracts\TenantContextInterface;
use Modules\Core\Models\Empresa;

/** Adaptador do Spatie Activitylog, sem expor o pacote aos módulos consumidores. */
class AuditLogger implements AuditLoggerInterface
{
    private const CHAVES_SENSIVEIS = [
        'nif',
        'email',
        'telefone',
        'phone',
        'morada',
        'address',
    ];

    public function __construct(private readonly TenantContextInterface $tenantContext) {}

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

        $this->validarContexto($subject, 'O assunto do evento de auditoria');
        $this->validarContexto($causer, 'O autor do evento de auditoria');

        $empresaSubject = $this->empresaDoModelo($subject);
        $empresaCauser = $this->empresaDoModelo($causer);

        if ($empresaSubject !== null && $empresaCauser !== null && $empresaSubject !== $empresaCauser) {
            throw new DomainException('O autor e o assunto do evento pertencem a empresas diferentes.');
        }

        $logger = activity($logName)->withProperties($this->filtrarPropriedades($properties));

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($causer !== null) {
            $logger->causedBy($causer);
        }

        $logger->log($description);
    }

    private function validarContexto(?Model $model, string $mensagem): void
    {
        $empresaId = $this->empresaDoModelo($model);
        $tenantId = $this->tenantContext->id();

        if ($empresaId !== null && $tenantId !== null && $empresaId !== $tenantId) {
            throw new DomainException($mensagem.' pertence a outra empresa.');
        }
    }

    private function empresaDoModelo(?Model $model): ?int
    {
        if ($model === null) {
            return null;
        }

        if ($model instanceof Empresa) {
            return (int) $model->getKey();
        }

        $empresaId = $model->getAttribute('empresa_id');

        return $empresaId === null ? null : (int) $empresaId;
    }

    /**
     * @param  array<string|int, mixed>  $properties
     * @return array<string|int, mixed>
     */
    private function filtrarPropriedades(array $properties): array
    {
        $resultado = [];

        foreach ($properties as $chave => $valor) {
            $normalizada = is_string($chave)
                ? preg_replace('/[^a-z0-9]/', '', strtolower($chave))
                : null;

            if ($normalizada !== null && $this->chaveSensivel($normalizada)) {
                continue;
            }

            $resultado[$chave] = is_array($valor)
                ? $this->filtrarPropriedades($valor)
                : $valor;
        }

        return $resultado;
    }

    private function chaveSensivel(string $chave): bool
    {
        if (in_array($chave, ['empresaid', 'escopo'], true)
            || in_array($chave, self::CHAVES_SENSIVEIS, true)) {
            return true;
        }

        return preg_match(
            '/password|token|secret|credential|recoverycode|authorization|cookie|session|privatekey|apikey|twofactor|\botp\b/',
            $chave,
        ) === 1;
    }
}
