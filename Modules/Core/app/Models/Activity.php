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
            $contexto = app(TenantContextInterface::class)->id();
            $empresaSubject = self::empresaDoModelo($activity->subject);
            $empresaCauser = self::empresaDoModelo($activity->causer);

            // O assunto é a fonte mais específica para eventos automáticos.
            // Operações de plataforma podem criar uma Empresa enquanto existe
            // outro tenant no contexto; a validação estrita dos eventos manuais
            // é feita no AuditLogger, não neste hook global do Spatie.
            $empresaId = $empresaSubject ?? $empresaCauser ?? $contexto;

            if ($empresaId !== null) {
                $activity->setAttribute('empresa_id', $empresaId);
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
