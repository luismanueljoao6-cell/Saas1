<?php

namespace Modules\Core\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Contracts\TenantContextInterface;
use Modules\Core\Models\Scopes\ActivityTenantScope;
use Modules\Core\Services\PlatformAuditLogger;
use Modules\Core\Services\TenantManager;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * Modelo central de auditoria com associação explícita à empresa.
 *
 * Eventos antigos e eventos sem tenant comprovado permanecem em "legado".
 * Todas as leituras ficam isoladas por scope global; consultas de plataforma/legado exigem serviço autorizado.
 */
class Activity extends SpatieActivity
{
    protected static function booted(): void
    {
        // Fail-closed: até consultas Eloquent diretas ficam limitadas ao tenant.
        static::addGlobalScope(new ActivityTenantScope);

        static::creating(function (self $activity): void {
            $tenant = app(TenantContextInterface::class);
            $manager = app(TenantManager::class);

            // O escopo de plataforma só pode ser atribuído dentro do bypass
            // explícito do Core; ausência de tenant, por si só, nunca o concede.
            if ($activity->getAttribute('escopo') === 'plataforma') {
                if (! PlatformAuditLogger::podeRegistar($activity)
                    || ! $manager->emBypass()
                    || $tenant->id() !== null) {
                    throw new DomainException('Eventos de plataforma exigem contexto administrativo explícito.');
                }

                $causer = $activity->causer;

                if ($causer !== null
                    && (! $causer instanceof User
                        || ! $causer->is_super_admin
                        || $causer->empresa_id !== null)) {
                    throw new DomainException('O autor do evento de plataforma não está autorizado.');
                }

                if (self::empresaDoModelo($activity->subject) !== null) {
                    throw new DomainException('Um evento de plataforma não pode referenciar dados de uma empresa.');
                }

                $activity->setAttribute('empresa_id', null);

                return;
            }

            $candidatas = [
                $tenant->id(),
                self::empresaDoModelo($activity->subject),
                self::empresaDoModelo($activity->causer),
            ];

            $empresas = array_values(array_unique(array_filter(
                $candidatas,
                static fn (?int $id): bool => $id !== null,
            )));

            // Só associar à empresa quando todas as fontes disponíveis concordam.
            // Em caso de conflito, preservar o evento como legado evita atribuição
            // incorreta entre tenants e não confunde eventos de plataforma com empresa.
            if (count($empresas) === 1) {
                $activity->setAttribute('empresa_id', $empresas[0]);
                $activity->setAttribute('escopo', 'empresa');
            } else {
                $activity->setAttribute('empresa_id', null);
                $activity->setAttribute('escopo', 'legado');
            }
        });
    }

    private static function empresaDoModelo(?Model $model): ?int
    {
        if ($model === null) {
            return null;
        }

        if ($model instanceof Empresa) {
            return (int) $model->getKey();
        }

        if ($model->getAttribute('empresa_id') !== null) {
            return (int) $model->getAttribute('empresa_id');
        }

        return null;
    }

    public function scopeDaEmpresa(Builder $query, int $empresaId): Builder
    {
        return $query->where('escopo', 'empresa')->where('empresa_id', $empresaId);
    }
}
