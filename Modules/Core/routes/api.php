<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API do módulo Core
|--------------------------------------------------------------------------
| Requer laravel/sanctum instalado e configurado (não incluído neste
| módulo). Serve principalmente para uma futura app móvel ou SPA separada
| consultar a empresa do utilizador autenticado.
*/
Route::middleware(['auth:sanctum', 'tenant', 'throttle:api'])->group(function () {
    Route::get('/core/empresa', function (Request $request) {
        return $request->user()->empresa()->select([
            'id', 'nome_comercial', 'nif', 'estado_subscricao', 'subscricao_expira_em',
        ])->first();
    })->name('api.core.empresa');
});

/*
 * Relatórios CSP são enviados pelos navegadores sem autenticação. A rota
 * aceita apenas o formato legado report-uri, limita o tamanho e regista
 * campos selecionados (nunca o payload completo nem URLs com query string).
 */
Route::post('/csp-report', function (Request $request) {
    if (strlen($request->getContent()) > 16_384) {
        return response()->noContent(413);
    }

    // report-uri envia application/csp-report, que nem sempre é reconhecido
    // pelo parser JSON automático do Laravel. Ler o corpo independentemente
    // do Content-Type e validar explicitamente a estrutura recebida.
    $relatorio = json_decode($request->getContent(), true);
    $violacao = is_array($relatorio) ? ($relatorio['csp-report'] ?? null) : null;

    if (! is_array($violacao)) {
        return response()->noContent();
    }

    $campos = [];
    foreach (['violated-directive', 'effective-directive', 'blocked-uri', 'source-file'] as $campo) {
        $valor = $violacao[$campo] ?? null;

        if (is_string($valor) && $valor !== '') {
            // Não guardar query strings, fragmentos nem valores sem limite.
            $valor = preg_replace('/[?#].*$/', '', $valor);
            $campos[$campo] = mb_substr($valor, 0, 500);
        }
    }

    if ($campos !== []) {
        Log::notice('Violação de Content Security Policy reportada pelo browser.', [
            'violacao' => $campos,
        ]);
    }

    return response()->noContent();
})->middleware('throttle:30,1')->name('api.core.csp-report');
