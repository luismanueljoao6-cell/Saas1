<?php

namespace Modules\Core\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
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
            $subject = $activity->subject;
            $causer = $activity->causer;

            $empresaSubject = self::empresaDoModelo($subject);
            $empresaCauser = self::empresaDoModelo($causer);

            if ($empresaSubject !== null && $contexto !== null && $empresaSubject !== $contexto) {
                throw new DomainException('O evento de auditoria pertence a outra empresa.');
            }

            if ($empresaCauser !== null && $contexto !== null && $empresaCauser !== $contexto) {
                throw new DomainException('O autor do evento de auditoria pertence a outra empresa.');
            }

            if ($empresaSubject !== null && $empresaCauser !== null && $empresaSubject !== $empresaCauser) {
                throw new DomainException('O autor e o assunto do evento pertencem a empresas diferentes.');
            }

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

    private static function empresaDoModelo(?\Illuminate\Database\Eloquent\Model $model): ?int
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

    public function scopeDaPlataforma(Builder $query): Builder
    {
        return $query->where('escopo', 'plataforma')->whereNull('empresa_id');
    }
}
