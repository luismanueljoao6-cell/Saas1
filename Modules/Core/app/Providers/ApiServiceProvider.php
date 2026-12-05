<?php

namespace Modules\Core\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Limites de pedidos da API do Core, partilhados pelos módulos.
 */
class ApiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // A rota executa auth:sanctum antes deste limitador.
        // Assim, cada utilizador tem o seu próprio limite; pedidos sem
        // identidade autenticada usam o IP como fallback.
        RateLimiter::for('api', function (Request $request) {
            $utilizador = $request->user('sanctum');

            return Limit::perMinute(60)->by(
                $utilizador
                    ? 'u|'.$utilizador->getAuthIdentifier()
                    : 'ip|'.$request->ip(),
            );
        });

        // A emissão de tokens tem um limite próprio por conta. A autenticação
        // Sanctum ocorre antes deste middleware; o IP é apenas fallback.
        RateLimiter::for('api-token-emission', function (Request $request) {
            $utilizador = $request->user('sanctum');

            return Limit::perMinute(5)->by(
                $utilizador
                    ? 'u|'.$utilizador->getAuthIdentifier()
                    : 'ip|'.$request->ip(),
            );
        });
    }
}
