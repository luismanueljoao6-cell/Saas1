<?php

namespace Modules\Core\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Core\Models\Convite;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

final class ConvitePolicy
{
    /**
     * Revogar um convite: permissão de convidar E convite da mesma empresa. O binding já
     * é filtrado pela TenantScope (convite de outra empresa = 404); esta é a segunda
     * barreira e não deve sair.
     */
    public function revogar(User $ator, Convite $convite): Response
    {
        if (! Acesso::pode($ator, PapeisCore::UTILIZADORES_CONVIDAR)) {
            return Response::deny();
        }

        return $ator->empresa_id !== null && (int) $ator->empresa_id === (int) $convite->empresa_id
            ? Response::allow()
            : Response::deny();
    }
}
