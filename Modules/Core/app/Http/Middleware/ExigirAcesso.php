<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso nas rotas: ->middleware('acesso:core.servicos.gerir')
 * Passa se o utilizador tiver QUALQUER uma das permissões indicadas (ver Acesso,
 * que explica o fallback transitório). Tem de correr DEPOIS de 'tenant'.
 */
class ExigirAcesso
{
    public function handle(Request $request, Closure $next, string ...$permissoes): Response
    {
        $utilizador = $request->user();

        abort_unless(
            $utilizador instanceof User
                && collect($permissoes)->contains(fn (string $permissao) => Acesso::pode($utilizador, $permissao)),
            403,
            'Não tens permissão para aceder a esta área.',
        );

        return $next($request);
    }
}
