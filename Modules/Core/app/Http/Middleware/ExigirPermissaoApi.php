<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige simultaneamente a permissão atual do utilizador e a ability do token.
 * Tokens de sessão/transientes e tokens sem a ability explícita são recusados.
 */
class ExigirPermissaoApi
{
    public function handle(Request $request, Closure $next, string $permissao): Response
    {
        $utilizador = $request->user();

        abort_unless($utilizador && $utilizador->can($permissao), Response::HTTP_FORBIDDEN);

        $token = $utilizador->currentAccessToken();

        abort_unless(
            $token instanceof PersonalAccessToken
                && in_array($permissao, $token->abilities ?? [], true),
            Response::HTTP_FORBIDDEN,
        );

        return $next($request);
    }
}
