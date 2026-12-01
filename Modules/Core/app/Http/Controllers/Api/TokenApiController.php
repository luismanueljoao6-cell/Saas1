<?php

namespace Modules\Core\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Models\User;
use Modules\Core\Services\ApiTokenService;
use Symfony\Component\HttpFoundation\Response;

class TokenApiController extends Controller
{
    public function __construct(private readonly ApiTokenService $tokens) {}

    public function index(Request $request): JsonResponse
    {
        $utilizador = $this->utilizador($request);

        return response()->json([
            'data' => $utilizador->tokens()
                ->latest('id')
                ->get(['id', 'name', 'abilities', 'last_used_at', 'expires_at', 'created_at'])
                ->map(fn ($token) => [
                    'id' => $token->id,
                    'nome' => $token->name,
                    'permissoes' => $token->abilities ?? [],
                    'ultimo_uso_em' => $token->last_used_at,
                    'expira_em' => $token->expires_at,
                    'criado_em' => $token->created_at,
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'password' => ['required', 'string', 'max:255'],
            'codigo' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $emitido = $this->tokens->emitir(
            $this->utilizador($request),
            $dados['name'],
            $dados['password'],
            $dados['codigo'],
        );

        return response()->json([
            'token' => $emitido['token']->plainTextToken,
            'tipo' => 'Bearer',
            'nome' => $dados['name'],
            'permissoes' => $emitido['permissoes'],
            'expira_em' => $emitido['expira_em']->toISOString(),
            'aviso' => 'Guarda este token agora. Não voltará a ser apresentado.',
        ], Response::HTTP_CREATED)->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request, int $token): JsonResponse
    {
        $apagados = $this->utilizador($request)->tokens()->whereKey($token)->delete();

        abort_unless($apagados === 1, Response::HTTP_NOT_FOUND);

        return response()->json(['message' => 'Token revogado.']);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $utilizador = $this->utilizador($request);
        $quantidade = $utilizador->tokens()->count();
        $utilizador->tokens()->delete();

        return response()->json([
            'message' => 'Todos os tokens API foram revogados.',
            'revogados' => $quantidade,
        ]);
    }

    private function utilizador(Request $request): User
    {
        /** @var User $utilizador */
        $utilizador = $request->user();

        return $utilizador;
    }
}
