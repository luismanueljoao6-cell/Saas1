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
}
