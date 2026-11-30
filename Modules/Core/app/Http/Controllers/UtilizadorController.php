<?php

namespace Modules\Core\Http\Controllers;

use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Modules\Core\Contracts\LimitesDaEmpresa;
use Modules\Core\Http\Requests\ConfirmarPalavraPasseRequest;
use Modules\Core\Http\Requests\ConvidarUtilizadorRequest;
use Modules\Core\Models\Convite;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\ConviteService;
use Modules\Core\Services\DoisFatoresService;
use Modules\Core\Services\SessaoDispositivoService;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Utilizadores da empresa. Novos utilizadores entram por convite
 * (ConviteService): recebem uma ligação por e-mail e escolhem eles
 * próprios a palavra-passe. O administrador nunca a conhece.
 */
class UtilizadorController extends Controller
{
    public function __construct(
        protected LimitesDaEmpresa $limites,
        protected ConviteService $convites,
    ) {
        // A promoção de propriedades já trata da inicialização das dependências.
    }

    public function index(Request $request): View
    {
        Gate::authorize('verLista', User::class);

        return view('core::utilizadores.index', [
            'utilizadores' => $request->user()->empresa->utilizadores()->orderBy('name')->get(),
            // A TenantScope do model restringe aos convites desta empresa.
            'convites' => Convite::query()->pendentes()->latest()->get(),
        ]);
    }

    public function store(ConvidarUtilizadorRequest $request): RedirectResponse
    {
        $admin = $request->user();
        $email = $request->validated('email');

        try {
            $this->convites->convidar(
                $admin,
                $email,
                $request->validated('name'),
                $request->boolean('administrador'),
            );
        } catch (DomainException $e) {
            return back()->withInput()->with('erro', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Falha ao enviar convite', ['empresa_id' => $admin->empresa_id, 'erro' => $e->getMessage()]);

            return back()->withInput()->with(
                'erro',
                'Não foi possível enviar o convite. Tenta novamente (convidar o mesmo e-mail outra vez substitui o convite anterior).'
            );
        }

        return back()->with('sucesso', "Convite enviado para {$email}.");
    }

    public function revogarConvite(Request $request, Convite $convite): RedirectResponse
    {
        $admin = $request->user();

        // Permissão de convidar E mesma empresa (segunda barreira: o binding já é filtrado
        // pela TenantScope, convite de outra empresa = 404) vivem na ConvitePolicy.
        Gate::authorize('revogar', $convite);

        $this->convites->revogar($admin, $convite);

        return back()->with('sucesso', 'Convite revogado.');
    }

    public function alternarAtivo(Request $request, User $utilizador): RedirectResponse
    {
        $admin = $request->user();

        // User não usa BelongsToTenant (ver nota no model), por isso o route model binding
        // NÃO filtra por empresa: a UserPolicy::gerir é a única barreira contra desativar
        // alguém de outra empresa (e exige a permissão). Nunca deve ser removida.
        Gate::authorize('gerir', $utilizador);

        $dados = $request->validate([
            'ativo' => ['required', 'boolean'],
        ]);
        $ativoPretendido = (bool) $dados['ativo'];

        if ((int) $admin->id === (int) $utilizador->id && $ativoPretendido === false) {
            return back()->with('erro', 'Não podes desativar a tua própria conta.');
        }

        try {
            [$utilizadorAtual, $mensagem] = DB::transaction(function () use ($admin, $utilizador, $ativoPretendido) {
                $empresa = Empresa::query()
                    ->lockForUpdate()
                    ->findOrFail($admin->empresa_id);

                // Relê quem atua sob o bloqueio da empresa. Dois administradores a
                // desativarem-se um ao outro em simultâneo passam ambos pelo middleware;
                // sem esta releitura o 2.º (já desativado pelo 1.º) desativava o outro e a
                // empresa ficava sem nenhum administrador ativo. Quem atua nunca é o alvo
                // (desativar a própria conta é recusado acima), por isso fica sempre um.
                $administradorAtual = User::query()
                    ->where('empresa_id', $empresa->id)
                    ->lockForUpdate()
                    ->find($admin->id);

                abort_unless(
                    $administradorAtual !== null
                        && $administradorAtual->ativo
                        && Acesso::pode($administradorAtual, PapeisCore::UTILIZADORES_GERIR),
                    403,
                );

                $utilizadorAtual = User::query()
                    ->where('empresa_id', $empresa->id)
                    ->lockForUpdate()
                    ->findOrFail($utilizador->id);

                // O pedido declara o estado final: repetições e retries são
                // idempotentes e nunca invertem acidentalmente o estado.
                if ((bool) $utilizadorAtual->ativo === $ativoPretendido) {
                    return [$utilizadorAtual, null];
                }

                // Reativar também conta para o limite. A contagem e a
                // alteração ficam serializadas pela linha da empresa.
                if ($ativoPretendido && ($mensagem = $this->mensagemSeLimiteAtingido($empresa))) {
                    return [null, $mensagem];
                }

                $utilizadorAtual->update(['ativo' => $ativoPretendido]);

                // Conta desativada perde também as credenciais de API (Sanctum).
                if ($ativoPretendido === false) {
                    $utilizadorAtual->tokens()->delete();
                }

                return [$utilizadorAtual, null];
            });
        } catch (HttpExceptionInterface $e) {
            // Autorização negada dentro da transação (403): não é uma falha técnica.
            throw $e;
        } catch (Throwable $e) {
            Log::error('Falha ao alterar estado do utilizador', [
                'empresa_id' => $admin->empresa_id,
                'utilizador_id' => $utilizador->id,
                'erro' => $e->getMessage(),
            ]);

            return back()->with('erro', 'Não foi possível alterar o estado do utilizador. Tenta novamente.');
        }

        if ($mensagem !== null) {
            return back()->with('erro', $mensagem);
        }

        return back()->with('sucesso', $utilizadorAtual->ativo ? 'Utilizador está ativo.' : 'Utilizador está desativado.');
    }

    /**
     * Repõe o 2FA de outro utilizador da mesma empresa.
     * Exige reautenticação do administrador e revalida autorização sob bloqueio.
     */
    public function reporDoisFatores(ConfirmarPalavraPasseRequest $request, User $utilizador): RedirectResponse
    {
        $admin = $request->user();

        // Nunca a própria conta, só quem se pode gerir (permissão E mesma empresa).
        Gate::authorize('reporDoisFatores', $utilizador);

        $sessoesRevogadas = DB::transaction(function () use ($admin, $utilizador) {
            $empresa = Empresa::query()->lockForUpdate()->findOrFail($admin->empresa_id);

            $administradorAtual = User::query()
                ->where('empresa_id', $empresa->id)
                ->lockForUpdate()
                ->findOrFail($admin->id);

            abort_unless(
                $administradorAtual->ativo
                    && Acesso::pode($administradorAtual, PapeisCore::UTILIZADORES_GERIR),
                403,
            );

            $alvo = User::query()
                ->where('empresa_id', $empresa->id)
                ->lockForUpdate()
                ->findOrFail($utilizador->id);

            app(DoisFatoresService::class)->reporPorAdministrador($alvo);

            return app(SessaoDispositivoService::class)->revogarTodas($alvo);
        });

        Log::info('Administrador repôs a autenticação em dois fatores de um utilizador.', [
            'ator_id' => $admin->id,
            'utilizador_id' => $utilizador->id,
            'empresa_id' => $admin->empresa_id,
        ]);

        $mensagem = 'A configuração 2FA foi reposta e os tokens de API foram revogados. O utilizador terá de configurar novamente a verificação em dois passos.';

        if ($sessoesRevogadas) {
            $mensagem .= ' As sessões web também foram terminadas.';
        } else {
            $mensagem .= ' Não foi possível terminar as sessões web: confirma se SESSION_DRIVER=database e se a tabela de sessões existe.';
        }

        return back()->with('sucesso', $mensagem);
    }

    protected function mensagemSeLimiteAtingido(Empresa $empresa): ?string
    {
        $limite = $this->limites->limite($empresa, 'max_utilizadores');

        if ($limite === null) {
            return null;
        }

        if ($empresa->utilizadores()->where('ativo', true)->count() < $limite) {
            return null;
        }

        return "O plano atual permite no máximo {$limite} utilizador(es) ativo(s). Desativa alguém ou passa para um plano superior.";
    }
}
