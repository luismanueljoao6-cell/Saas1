<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\Core\Models\User;
use Modules\Core\Services\ApiTokenService;

/**
 * Tokens de API do PRÓPRIO utilizador, pela interface web. É o caminho para o
 * primeiro token: a API (`/api/core/tokens`) exige já um token e o grupo `api`
 * não tem sessão. As regras de emissão vivem no `ApiTokenService`.
 *
 * Nenhuma ação recebe um id de utilizador: tudo corre sobre $request->user() e
 * revogar um token de outra conta responde 404. O segredo em claro só existe na
 * resposta que o mostra (nunca vai para a sessão) e essa resposta não é guardada
 * em cache.
 */
class TokensContaController extends Controller
{
    public function __construct(private readonly ApiTokenService $tokens) {}

    public function index(Request $request): Response
    {
        $utilizador = $this->utilizador($request);

        return $this->semCache(response()->view('core::conta.tokens', [
            'doisFatoresAtivos' => $utilizador->temDoisFatoresAtivos(),
            'diasValidade' => max(1, min(365, (int) config('core.api_tokens.expiration_days', 30))),
            'tokens' => $utilizador->tokens()
                ->latest('id')
                ->get(['id', 'name', 'abilities', 'last_used_at', 'expires_at', 'created_at']),
        ]));
    }

    public function store(Request $request): Response
    {
        $dados = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'password' => ['required', 'string', 'max:255'],
            'codigo' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $utilizador = $this->utilizador($request);

        $emitido = $this->tokens->emitir(
            $utilizador,
            $dados['name'],
            $dados['password'],
            $dados['codigo'],
        );

        Log::info('Token de API emitido pela conta.', [
            'utilizador_id' => $utilizador->id,
            'empresa_id' => $utilizador->empresa_id,
            'token_id' => $emitido['token']->accessToken->id,
        ]);

        return $this->semCache(response()->view('core::conta.token-emitido', [
            'token' => $emitido['token']->plainTextToken,
            'nome' => $dados['name'],
            'permissoes' => $emitido['permissoes'],
            'expiraEm' => $emitido['expira_em'],
        ]));
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $utilizador = $this->utilizador($request);
        $apagados = $utilizador->tokens()->whereKey($token)->delete();

        abort_unless($apagados === 1, Response::HTTP_NOT_FOUND);

        Log::info('Token de API revogado pela conta.', [
            'utilizador_id' => $utilizador->id,
            'empresa_id' => $utilizador->empresa_id,
            'token_id' => $token,
        ]);

        return redirect()->route('core.seguranca.tokens.index')
            ->with('sucesso', 'Token revogado.');
    }

    public function destroyAll(Request $request): RedirectResponse
    {
        $utilizador = $this->utilizador($request);
        $revogados = $utilizador->tokens()->delete();

        Log::info('Tokens de API revogados pela conta.', [
            'utilizador_id' => $utilizador->id,
            'empresa_id' => $utilizador->empresa_id,
            'revogados' => $revogados,
        ]);

        return redirect()->route('core.seguranca.tokens.index')
            ->with('sucesso', $revogados === 0
                ? 'Não havia tokens para revogar.'
                : 'Todos os tokens de API foram revogados.');
    }

    protected function semCache(Response $resposta): Response
    {
        return $resposta->header('Cache-Control', 'no-store, private');
    }

    protected function utilizador(Request $request): User
    {
        /** @var User $utilizador */
        $utilizador = $request->user();

        return $utilizador;
    }
}
