<?php

namespace Modules\Core\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Contracts\TenantContextInterface;
use Modules\Core\Models\Activity;

/**
 * Ponto de entrada para consultas do histórico pertencente à empresa atual.
 * Não disponibiliza consultas globais nem aceita empresa_id fornecido pelo cliente.
 */
class AuditActivityQuery
{
    public function __construct(private readonly TenantContextInterface $tenantContext) {}

    /**
     * @return Builder<Activity>
     */
    public function forCurrentTenant(): Builder
    {
        return Activity::query()->daEmpresa($this->tenantContext->requireTenant());
    }
}
