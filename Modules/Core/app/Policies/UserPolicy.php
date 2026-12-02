<?php

namespace Modules\Core\Policies;

use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

final class UserPolicy
{
    public function viewAny(User $utilizador): bool
    {
        return $utilizador->empresa_id !== null
            && Acesso::pode($utilizador, PapeisCore::UTILIZADORES_VER);
    }

    public function setActive(User $ator, User $alvo): bool
    {
        return $ator->empresa_id !== null
            && (int) $ator->empresa_id === (int) $alvo->empresa_id
            && Acesso::pode($ator, PapeisCore::UTILIZADORES_2FA_REPOR);
    }

    public function resetTwoFactors(User $ator, User $alvo): bool
    {
        return $ator->isNot($alvo)
            && $ator->empresa_id !== null
            && (int) $ator->empresa_id === (int) $alvo->empresa_id
            && Acesso::pode($ator, PapeisCore::UTILIZADORES_GERIR);
    }
}
