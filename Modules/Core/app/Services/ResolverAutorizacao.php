<?php

namespace Modules\Core\Services;

use Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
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
        $herdada = $utilizador->getPermissionsViaRoles()->contains(
            fn (Permission $permissaoHerdada): bool => (int) $permissaoHerdada->getKey() === (int) $permissao->getKey(),
        );

        if ($herdada) {
            return true;
        }

        // Capacidades de delegação/controlo só podem vir de papéis provisionados.
        if (in_array($ability, PapeisCore::PERMISSOES_NAO_DELEGAVEIS, true)) {
            return false;
        }

        // Concessões individuais vivem numa tabela própria, sempre limitadas
        // à empresa e ao utilizador; permissões diretas Spatie continuam ignoradas.
        return DB::table('concessoes_permissoes')
            ->where('empresa_id', $empresaAtual)
            ->where('utilizador_id', $utilizador->getKey())
            ->where('permissao_id', $permissao->getKey())
            ->where('ativa', true)
            ->exists();
    }
}
