<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em todas as respostas do grupo 'web'.
 *
 * A política CSP é aplicada exclusivamente às rotas do Core. As páginas Core
 * usam JavaScript externo sem Alpine clássico, handlers inline ou eval.
 * Os restantes módulos continuam fora do âmbito CSP desta fase.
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

        if ($request->isSecure()) {
            $cabecalhos['Strict-Transport-Security'] = 'max-age=31536000';
        }

        $rota = $request->route();
        $nomeRota = $rota?->getName();
        $acaoRota = $rota?->getActionName();
        $acaoDoCore = is_string($acaoRota)
            && str_starts_with($acaoRota, 'Modules\\Core\\Http\\Controllers\\');

        $rotaFaturacao = is_string($nomeRota) && str_starts_with($nomeRota, 'faturacao.');
        $aplicarCsp = $nomeRota === 'inicio'
            || $rotaFaturacao
            || (is_string($nomeRota)
                && (str_starts_with($nomeRota, 'core.')
                    || str_starts_with($nomeRota, 'password.')
                    || str_starts_with($nomeRota, 'verification.')))
            || $acaoDoCore;

        if ($aplicarCsp) {
            $modoCsp = config('core.seguranca.csp_modo', 'report-only');
            if (! in_array($modoCsp, ['off', 'report-only', 'enforce'], true)) {
                $modoCsp = 'report-only';
            }

            // A Faturação entra primeiro em diagnóstico; só passa a enforce
            // depois de validar os fluxos e rever os relatórios do browser.
            if ($rotaFaturacao && $modoCsp !== 'off') {
                $modoCsp = 'report-only';
            }

            if (in_array($modoCsp, ['report-only', 'enforce'], true)) {
                $politica = implode('; ', [
                    "default-src 'self'",
                    "base-uri 'self'",
                    "form-action 'self'",
                    "frame-ancestors 'self'",
                    "object-src 'none'",
                    "script-src 'self'",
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
