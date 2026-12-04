<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em todas as respostas do grupo 'web'.
 *
 * A política CSP cobre as rotas do Core e a página pública inicial. A
 * Faturação, o Armazém, o Atelier, o Estúdio e as Subscrições ficam em
 * Report-Only até à validação dos relatórios reais no browser.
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
        $rotaModuloReportOnly = is_string($nomeRota) && (
            str_starts_with($nomeRota, 'armazem.')
            || str_starts_with($nomeRota, 'atelier.')
            || str_starts_with($nomeRota, 'estudiomusica.')
            || str_starts_with($nomeRota, 'subscricoes.')
        );
        $aplicarCsp = $nomeRota === 'inicio'
            || $rotaFaturacao
            || $rotaModuloReportOnly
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

            // Os módulos migrados entram primeiro em diagnóstico; só passam
            // a enforce depois de validar fluxos e rever relatórios do browser.
            if (($rotaFaturacao || $rotaModuloReportOnly) && $modoCsp !== 'off') {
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
