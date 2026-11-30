<?php

namespace Modules\Core\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Core\Contracts\TenantContextInterface;
use Modules\Core\Models\Activity;

/**
 * Ponto de entrada para consultas do histórico pertencente à empresa atual.
 * Não disponibiliza query builders nem aceita empresa_id fornecido pelo cliente.
 */
class AuditActivityQuery
{
    public function __construct(private readonly TenantContextInterface $tenantContext) {}

    public function paginate(int $perPage = 50): LengthAwarePaginator
    {
        $empresaId = $this->tenantContext->requireTenant();
        $perPage = max(1, min($perPage, 100));

        return Activity::query()
            ->daEmpresa($empresaId)
            ->latest('created_at')
            ->latest('id')
            ->paginate($perPage);
    }

    public function find(int $activityId): ?Activity
    {
        return Activity::query()
            ->daEmpresa($this->tenantContext->requireTenant())
            ->whereKey($activityId)
            ->first();
    }
}
