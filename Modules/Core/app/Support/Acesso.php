<?php

namespace Modules\Core\Support;

use Modules\Core\Models\User;

/**
 * Ponto único de verificação das permissões do Core, avaliado na empresa
 * do contexto atual (Spatie Permission com Teams). Sem permissão explícita,
 * o acesso é recusado independentemente do nome do papel.
 */
final class Acesso
{
    public static function pode(?User $utilizador, string $permissao): bool
    {
        if ($utilizador === null) {
            return false;
        }

        return $utilizador->can($permissao);
    }

    /**
     * Verifica se o utilizador tem pelo menos uma das permissões indicadas
     * através do Gate central, sem consultar diretamente os pivots do Spatie.
     *
     * @param  array<int, string>  $permissoes
     */
    public static function podeAlguma(?User $utilizador, array $permissoes): bool
    {
        if ($utilizador === null) {
            return false;
        }

        foreach (array_unique($permissoes) as $permissao) {
            if (is_string($permissao) && $permissao !== '' && $utilizador->can($permissao)) {
                return true;
            }
        }

        return false;
    }
}
