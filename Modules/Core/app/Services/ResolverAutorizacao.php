<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Resolve abilities que pertencem ao catálogo de permissões Spatie.
 *
 * Permissões herdadas de papéis são aceites apenas no tenant atual. Permissões
 * atribuídas diretamente ao utilizador não são consideradas: concessões
 * individuais só são aceites através do registo tenant-scoped do Core.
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

        $registrar = app(PermissionRegistrar::class);
        $permissao = $registrar->getPermissions([
            'name' => $ability,
            'guard_name' => 'web',
        ], true)->first();

        // A ability não pertence ao catálogo Spatie: não interceptar Policies/Gates.
        if ($permissao === null) {
            return null;
        }

        $empresaAtual = $registrar->getPermissionsTeamId();

        // Fail-closed: não autorizar sem tenant, com tenant diferente ou conta inativa.
        if ($empresaAtual === null
            || $utilizador->empresa_id === null
            || (int) $empresaAtual !== (int) $utilizador->empresa_id
            || ! $utilizador->ativo) {
            return false;
        }

        // Apenas permissões herdadas de papéis. Não usar can(), hasPermissionTo()
        // nem getAllPermissions(), pois podem incluir permissões diretas do utilizador.
        $herdada = $utilizador->getPermissionsViaRoles()->contains(
            fn (Permission $permissaoHerdada): bool => (int) $permissaoHerdada->getKey() === (int) $permissao->getKey(),
        );

        $administrador = $utilizador->hasRole('Administrador');

        // Administrador também exige a permissão explícita no seu papel:
        // não há fallback nem concessões individuais para contas Admin.
        if ($administrador) {
            return $herdada;
        }

        // Limites absolutos: capacidades reservadas só pertencem a Administrador.
        if (in_array($ability, PapeisCore::PERMISSOES_RESERVADAS, true)) {
            return false;
        }

        // A capacidade de delegar só pode ser herdada dos papéis de confiança.
        if (in_array($ability, PapeisCore::PERMISSOES_NAO_DELEGAVEIS, true)) {
            return $herdada && $utilizador->hasRole('Gestor');
        }

        // Para permissões operacionais do Core, o papel do destinatário define
        // o teto mesmo quando alguém atribui a permissão diretamente ao papel.
        if (in_array($ability, PapeisCore::PERMISSOES_DELEGAVEIS, true)
            && ! $this->papelPodeTer($utilizador, $ability)) {
            return false;
        }

        if ($herdada) {
            return true;
        }

        // Apenas o catálogo explicitamente delegável pode vir da tabela própria.
        if (! in_array($ability, PapeisCore::PERMISSOES_DELEGAVEIS, true)) {
            return false;
        }

        return DB::table('concessoes_permissoes')
            ->where('empresa_id', $empresaAtual)
            ->where('utilizador_id', $utilizador->getKey())
            ->where('permissao_id', $permissao->getKey())
            ->where('ativa', true)
            ->exists();
    }

    private function papelPodeTer(User $utilizador, string $ability): bool
    {
        foreach ($utilizador->getRoleNames() as $papel) {
            if (in_array($ability, PapeisCore::PERMISSOES_POR_PAPEL[$papel] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
}
