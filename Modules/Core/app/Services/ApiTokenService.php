<?php

namespace Modules\Core\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Modules\Core\Models\User;
use Spatie\Permission\PermissionRegistrar;

/**
 * Emissão de tokens de API (Sanctum) para o PRÓPRIO utilizador.
 *
 * É o único sítio com as regras de emissão. Serve a API (`POST /api/core/tokens`)
 * e a página da conta (`/conta/seguranca/tokens`), que é por onde se obtém o
 * primeiro token: o grupo `api` não tem sessão, por isso a API sozinha não o dá.
 *
 * Exige 2FA ativo, palavra-passe atual e um código TOTP de uso único. As
 * abilities nunca vêm do cliente: são as permissões efetivas do utilizador na
 * empresa do contexto atual (o middleware `tenant` já definiu a equipa Spatie).
 */
class ApiTokenService
{
    public function __construct(private readonly DoisFatoresService $doisFatores) {}

    /**
     * @return array{token: NewAccessToken, permissoes: list<string>, expira_em: Carbon}
     *
     * @throws ValidationException
     */
    public function emitir(User $utilizador, string $nome, string $palavraPasse, string $codigo): array
    {
        if (! $utilizador->temDoisFatoresAtivos()) {
            throw ValidationException::withMessages([
                'codigo' => 'Ativa a verificação em dois passos antes de emitir tokens API.',
            ]);
        }

        if (! Hash::check($palavraPasse, $utilizador->password)) {
            throw ValidationException::withMessages([
                'password' => 'A palavra-passe indicada não está correta.',
            ]);
        }

        if (! $this->doisFatores->validarCodigo($utilizador, $codigo)) {
            throw ValidationException::withMessages([
                'codigo' => 'O código de dois fatores é inválido ou já foi utilizado.',
            ]);
        }

        $permissoes = $this->permissoesEfetivas($utilizador);

        $dias = max(1, min(365, (int) config('core.api_tokens.expiration_days', 30)));
        $expiraEm = now()->addDays($dias);

        return [
            'token' => $utilizador->createToken($nome, $permissoes, $expiraEm),
            'permissoes' => $permissoes,
            'expira_em' => $expiraEm,
        ];
    }

    /**
     * Permissões do catálogo que o resolver central (Gate) concede atualmente.
     * getAllPermissions() não representa a decisão efetiva: inclui permissões
     * diretas rejeitadas pelo Core e não inclui concessões individuais válidas.
     *
     * O middleware api.permissao volta a exigir can() em cada pedido; assim,
     * uma ability gravada no token nunca substitui a autorização atual.
     *
     * @return list<string>
     */
    private function permissoesEfetivas(User $utilizador): array
    {
        return app(PermissionRegistrar::class)
            ->getPermissions(['guard_name' => 'web'])
            ->pluck('name')
            ->filter(fn ($nome) => is_string($nome) && $nome !== '' && $utilizador->can($nome))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
