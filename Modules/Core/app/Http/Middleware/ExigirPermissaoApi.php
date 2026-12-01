<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige simultaneamente a permissão atual do utilizador e a ability do token.
 * Assim, remover uma permissão no Spatie bloqueia-a imediatamente, mesmo que
 * o token tenha sido emitido antes dessa alteração.
 */
class ExigirPermissaoApi
{
    public function handle(Request $request, Closure $next, string $permissao): Response
    {
        $utilizador = $request->user();

        abort_unless($utilizador && $utilizador->can($permissao), Response::HTTP_FORBIDDEN);

        $token = $utilizador->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            abort_unless($token->can($permissao), Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
