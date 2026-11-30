<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em todas as respostas do grupo 'web'.
 *
 * Nunca substitui um cabeçalho que a resposta já tenha. A CSP começa em
 * Report-Only porque o layout Core é partilhado por vários módulos e ainda
 * existem scripts/estilos inline fora do Core. Só deve passar a enforce após
 * a migração e auditoria de todas as views que usam este layout.
 */
class CabecalhosDeSeguranca
{
    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        if (! config('core.seguranca.cabecalhos', true)) {
            return $resposta;
        }

        $cabecalhos = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];

        // HSTS só faz sentido (e só é aceite pelos navegadores) sobre HTTPS.
        if ($request->isSecure()) {
            $cabecalhos['Strict-Transport-Security'] = 'max-age=31536000';
        }

        // A CSP é uma etapa exclusiva do Core. O middleware de cabeçalhos
        // é global ao grupo web, mas não devemos antecipar a política dos
        // módulos que ainda serão auditados em fases próprias.
        $rota = $request->route();
        $nomeRota = $rota?->getName();
        $acaoRota = $rota?->getActionName();
        $acaoDoCore = is_string($acaoRota)
            && str_starts_with($acaoRota, 'Modules\\Core\\Http\\Controllers\\');

        // Algumas rotas Core usam nomes reservados pelo Laravel
        // (password.* e verification.*), por isso também verificamos o
        // controller proprietário em vez de depender apenas do prefixo.
        $aplicarCsp = (is_string($nomeRota) && str_starts_with($nomeRota, 'core.'))
            || $acaoDoCore;

        if ($aplicarCsp) {
            $modoCsp = config('core.seguranca.csp_modo', 'report-only');

            // Um valor inválido nunca deve desligar a política silenciosamente.
            if (! in_array($modoCsp, ['off', 'report-only', 'enforce'], true)) {
                $modoCsp = 'report-only';
            }

            if (in_array($modoCsp, ['report-only', 'enforce'], true)) {
                $politica = implode('; ', [
                    "default-src 'self'",
                    "base-uri 'self'",
                    "form-action 'self'",
                    "frame-ancestors 'self'",
                    "object-src 'none'",
                    "script-src 'self' https://cdn.jsdelivr.net",
                    "style-src 'self' https://fonts.bunny.net",
                    "font-src 'self' https://fonts.bunny.net data:",
                    "img-src 'self' data: blob:",
                    "connect-src 'self'",
                    'report-uri /api/csp-report',
                ]);

                $nomeCsp = $modoCsp === 'enforce'
                    ? 'Content-Security-Policy'
                    : 'Content-Security-Policy-Report-Only';

                $cabecalhos[$nomeCsp] = $politica;
            }
        }

        foreach ($cabecalhos as $nome => $valor) {
            if (! $resposta->headers->has($nome)) {
                $resposta->headers->set($nome, $valor);
            }
        }

        return $resposta;
    }
}
