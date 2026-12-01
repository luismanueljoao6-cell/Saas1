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
    public function __construct(
        private readonly TenantContextInterface $tenantContext,
        private readonly AuditPropertySanitizer $sanitizer,
    ) {}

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

        $logger = activity($logName)->withProperties($this->sanitizer->sanitize($properties));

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
}
