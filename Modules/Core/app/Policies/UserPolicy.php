<?php

namespace Modules\Core\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

/**
 * Utilizadores da empresa. User não usa BelongsToTenant, por isso o route model
 * binding NÃO filtra por empresa: `gerir` é a barreira contra agir sobre alguém de
 * outra empresa. Nunca deve ser contornada.
 */
final class UserPolicy
{
    /** Ver a lista de utilizadores da própria empresa. */
    public function verLista(User $ator): Response
    {
        return $this->exigir($ator, PapeisCore::UTILIZADORES_VER);
    }

    /** Agir (ativar/desativar, ...) sobre outro utilizador: permissão E mesma empresa. */
    public function gerir(User $ator, User $alvo): Response
    {
        $permissao = $this->exigir($ator, PapeisCore::UTILIZADORES_GERIR);

        if ($permissao->denied()) {
            return $permissao;
        }

        return $ator->empresa_id !== null && (int) $ator->empresa_id === (int) $alvo->empresa_id
            ? Response::allow()
            : Response::deny();
    }

    /** Repor o 2FA de outro utilizador: nunca o próprio e só de quem se pode gerir. */
    public function reporDoisFatores(User $ator, User $alvo): Response
    {
        if ($ator->is($alvo)) {
            return Response::deny('Não podes repor o teu próprio 2FA por aqui.');
        }

        return $this->gerir($ator, $alvo);
    }

    protected function exigir(User $ator, string $permissao): Response
    {
        return Acesso::pode($ator, $permissao) ? Response::allow() : Response::deny();
    }
}
