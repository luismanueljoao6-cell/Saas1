<?php

namespace Modules\Core\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Core\Services\DoisFatoresService;
use Symfony\Component\HttpFoundation\Response;

class TokenApiController extends Controller
{
    public function __construct(private readonly DoisFatoresService $doisFatores) {}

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

        $utilizador = $this->utilizador($request);

        if (! $utilizador->temDoisFatoresAtivos()) {
            throw ValidationException::withMessages([
                'codigo' => 'Ativa a verificação em dois passos antes de emitir tokens API.',
            ]);
        }

        if (! Hash::check($dados['password'], $utilizador->password)) {
            throw ValidationException::withMessages([
                'password' => 'A palavra-passe indicada não está correta.',
            ]);
        }

        if (! $this->doisFatores->validarCodigo($utilizador, $dados['codigo'])) {
            throw ValidationException::withMessages([
                'codigo' => 'O código de dois fatores é inválido ou já foi utilizado.',
            ]);
        }

        // O middleware tenant já definiu o contexto Spatie da empresa.
        // Nunca aceitar abilities fornecidas pelo cliente.
        $permissoes = $utilizador->getAllPermissions()
            ->pluck('name')
            ->filter(fn ($nome) => is_string($nome) && $nome !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $dias = max(1, min(365, (int) config('core.api_tokens.expiration_days', 30)));
        $expiraEm = now()->addDays($dias);
        $token = $utilizador->createToken($dados['name'], $permissoes, $expiraEm);

        return response()->json([
            'token' => $token->plainTextToken,
            'tipo' => 'Bearer',
            'nome' => $dados['name'],
            'permissoes' => $permissoes,
            'expira_em' => $expiraEm->toISOString(),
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
