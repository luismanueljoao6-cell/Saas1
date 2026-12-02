<?php

namespace Modules\Core\Services;

use Modules\Core\Models\User;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Resolve abilities que pertencem ao catálogo de permissões Spatie.
 *
 * Permissões herdadas de papéis são aceites apenas no tenant atual. Permissões
 * atribuídas diretamente ao utilizador não são consideradas: futuras
 * concessões individuais terão de passar pelo registo próprio do Core.
 */
final class ResolverAutorizacao
{
    public function decidir(mixed $utilizador, string $ability): ?bool
    {
        // Policies e Gates convencionais (ex.: view, update e abilities sem
        // namespace) continuam a ser resolvidos pelo mecanismo normal Laravel.
        if (! $utilizador instanceof User || ! str_contains($ability, '.')) {
            return null;
        }

        $permissao = Permission::query()
            ->where('name', $ability)
            ->where('guard_name', 'web')
            ->first();

        // A ability não pertence ao catálogo Spatie: não interceptar Policies/Gates.
        if ($permissao === null) {
            return null;
        }

        $empresaAtual = app(PermissionRegistrar::class)->getPermissionsTeamId();

        // Fail-closed: não autorizar sem tenant, com tenant diferente ou conta inativa.
        if ($empresaAtual === null
            || $utilizador->empresa_id === null
            || (int) $empresaAtual !== (int) $utilizador->empresa_id
            || ! $utilizador->ativo) {
            return false;
        }

        // Limites absolutos do Core: uma permissão herdada por outro papel
        // nunca pode transformar Gestor/Operador em Administrador.
        if (in_array($ability, PapeisCore::PERMISSOES_RESERVADAS, true)
            && ! $utilizador->hasRole('Administrador')) {
            return false;
        }

        // Apenas permissões herdadas de papéis. Não usar can(), hasPermissionTo()
        // nem getAllPermissions(), pois podem incluir permissões diretas do utilizador.
        return $utilizador->getPermissionsViaRoles()->contains(
            fn (Permission $herdada): bool => (int) $herdada->getKey() === (int) $permissao->getKey(),
        );
    }
}
