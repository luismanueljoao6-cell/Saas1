<?php

namespace Modules\Core\Support;

use Modules\Core\Models\User;
use Modules\Core\Services\RegistoEmpresaService;

/**
 * Pergunta única "este utilizador pode fazer isto?" para as permissões do Core
 * (PapeisCore::PERMISSOES), avaliada na empresa do contexto atual (Spatie com Teams).
 *
 * TRANSIÇÃO (CORE-05 passo 3): enquanto o passo 3b não a retira, o papel
 * Administrador continua a valer. Assim as empresas anteriores às permissões do
 * Core, cujo papel ainda não as tem, não perdem acesso na primeira implantação.
 * O fallback sai quando `php artisan core:permissoes-verificar` passar em todos os ambientes.
 */
final class Acesso
{
    public static function pode(?User $utilizador, string $permissao): bool
    {
        if ($utilizador === null) {
            return false;
        }

        return $utilizador->can($permissao)
            || $utilizador->hasRole(RegistoEmpresaService::PAPEL_ADMINISTRADOR);
    }
}
