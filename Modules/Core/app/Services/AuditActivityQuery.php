<?php

namespace Modules\Core\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Core\Contracts\TenantContextInterface;
use Modules\Core\Models\Activity;
use Modules\Core\Models\Scopes\ActivityTenantScope;
use Modules\Core\Models\User;

/**
 * Consultas separadas para o histórico de empresa e o histórico global.
 * Nunca aceita empresa_id ou escopo fornecido pelo cliente.
 */
class AuditActivityQuery
{
    public function __construct(
        private readonly TenantContextInterface $tenantContext,
        private readonly TenantManager $tenantManager,
    ) {}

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

    /**
     * Consulta global isolada, reservada a superadministradores sem empresa.
     */
    public function paginatePlataforma(int $perPage = 50): LengthAwarePaginator
    {
        $this->autorizarPlataforma();
        $perPage = max(1, min($perPage, 100));

        return $this->tenantManager->semTenant(fn (): LengthAwarePaginator => Activity::withoutGlobalScope(ActivityTenantScope::class)
            ->where('escopo', 'plataforma')
            ->whereNull('empresa_id')
            ->latest('created_at')
            ->latest('id')
            ->paginate($perPage));
    }

    public function findPlataforma(int $activityId): ?Activity
    {
        $this->autorizarPlataforma();

        return $this->tenantManager->semTenant(fn (): ?Activity => Activity::withoutGlobalScope(ActivityTenantScope::class)
            ->where('escopo', 'plataforma')
            ->whereNull('empresa_id')
            ->whereKey($activityId)
            ->first());
    }

    private function autorizarPlataforma(): void
    {
        $utilizador = auth()->user();

        if ($utilizador instanceof User === false || $utilizador->ehSuperAdminDaPlataforma() === false) {
            throw new AuthorizationException('A consulta do histórico da plataforma exige superadministrador.');
        }
    }
}
