<?php

namespace Modules\Core\Policies;

use Modules\Core\Models\Convite;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

final class ConvitePolicy
{
    public function viewAny(User $utilizador): bool
    {
        return $utilizador->empresa_id !== null
            && Acesso::pode($utilizador, PapeisCore::UTILIZADORES_VER);
    }

    public function create(User $utilizador): bool
    {
        return $utilizador->empresa_id !== null
            && Acesso::pode($utilizador, PapeisCore::UTILIZADORES_CONVIDAR);
    }

    public function revoke(User $utilizador, Convite $convite): bool
    {
        if ($utilizador->empresa_id === null
            || (int) $utilizador->empresa_id !== (int) $convite->empresa_id
            || ! Acesso::pode($utilizador, PapeisCore::UTILIZADORES_CONVIDAR)) {
            return false;
        }

        $papel = (bool) $convite->administrador
            ? 'Administrador'
            : ($convite->papel ?: 'Utilizador');

        // Gestor só revoga convites de perfis operacionais.
        return $utilizador->hasRole('Administrador')
            || ! in_array($papel, ['Administrador', 'Gestor'], true);
    }
}
