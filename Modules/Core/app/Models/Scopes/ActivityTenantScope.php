<?php

namespace Modules\\Core\\Models\\Scopes;

use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Scope;
use Modules\\Core\\Contracts\\TenantContextInterface;

/**
 * Isola as leituras de auditoria por empresa e falha em segurança sem tenant.
 *
 * Consultas globais/legadas exigem remoção explícita deste scope num serviço
 * autorizado e filtros próprios; nunca são abertas pela ausência de tenant.
 */
class ActivityTenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $empresaId = app(TenantContextInterface::class)->id();

        if ($empresaId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder
            ->where($model->qualifyColumn('escopo'), 'empresa')
            ->where($model->qualifyColumn('empresa_id'), $empresaId);
    }
}
