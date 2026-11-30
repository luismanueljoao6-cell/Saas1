<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Contracts\TenantContextInterface;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * Modelo central de auditoria com associação explícita à empresa.
 *
 * Eventos antigos e eventos sem tenant comprovado permanecem em "legado".
 * A consulta deve ser sempre filtrada por empresa/escopo no serviço autorizado.
 */
class Activity extends SpatieActivity
{
    protected static function booted(): void
    {
        static::creating(function (self $activity): void {
            $candidatas = [
                app(TenantContextInterface::class)->id(),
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
