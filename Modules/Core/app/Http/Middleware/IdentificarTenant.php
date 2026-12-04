<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Core\Exceptions\TenantNaoEncontradoException;
use Modules\Core\Models\User;
use Modules\Core\Services\TenantManager;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deve correr DEPOIS do middleware 'auth' em qualquer rota autenticada de
 * negócio. Define o tenant atual a partir da empresa do utilizador — nunca
 * a partir de input do próprio pedido (query string, header, etc.), para
 * impedir que um utilizador autenticado se faça passar por outra empresa.
 */
class IdentificarTenant
{
    public function __construct(protected TenantManager $tenantManager) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Não confiar no estado deixado por outro pedido, sobretudo em
        // Octane e outros processos PHP persistentes.
        $this->tenantManager->clear();
        $registrar = class_exists(PermissionRegistrar::class)
            ? app(PermissionRegistrar::class)
            : null;

        if ($registrar !== null) {
            $registrar->setPermissionsTeamId(null);
        }

        try {
            $utilizador = Auth::user();

            if (! $utilizador) {
                // Não deveria acontecer se 'auth' correr antes, mas falha em
                // segurança de qualquer forma.
                throw new TenantNaoEncontradoException;
            }

            // O Spatie mantém as relações roles/permissions em cache no model.
            // Como o team ID foi limpo no início do middleware, invalida também
            // relações que possam ter sido carregadas antes desta identificação.
            $utilizador->unsetRelation('roles')->unsetRelation('permissions');

            // Um utilizador desativado deixa de ter acesso IMEDIATAMENTE, mesmo
            // com a sessão já aberta (antes, `ativo` só era verificado no login).
            if (! $utilizador->ativo) {
                Log::info('Sessão terminada: utilizador desativado.', ['utilizador_id' => $utilizador->id]);

                return $this->terminarSessao(
                    $request,
                    'Esta conta está desativada.',
                    'Esta conta foi desativada. Contacta o administrador da tua empresa.',
                );
            }

            // Empresa eliminada logicamente: a relação ignora registos eliminados,
            // por isso null aqui = empresa indisponível. Vale para TODAS as rotas
            // com 'tenant' (não só as que também têm 'subscricao.ativa') e falha
            // em segurança. O super admin não pertence a nenhuma empresa.
            if ($utilizador instanceof User && $utilizador->empresaIndisponivel()) {
                Log::info('Sessão terminada: empresa indisponível.', [
                    'utilizador_id' => $utilizador->id,
                    'empresa_id' => $utilizador->empresa_id,
                ]);

                return $this->terminarSessao(
                    $request,
                    'A empresa desta conta já não está disponível.',
                    'A empresa desta conta já não está disponível. Contacta o suporte.',
                );
            }

            // Com CORE_EXIGIR_EMAIL_VERIFICADO=true só passam contas com o e-mail
            // verificado. Todas as rotas de negócio usam este middleware, por isso
            // a regra vale para todos os módulos. As rotas de verificação não
            // passam por aqui (evita ciclos de redirecionamento).
            if ($this->emailPorVerificar($utilizador)) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    abort(403, 'O teu e-mail ainda não foi verificado.');
                }

                return redirect()->route('verification.notice');
            }

            // Só o superadministrador global, sem empresa associada, pode
            // aceder às rotas de plataforma sem contexto tenant.
            if ($utilizador instanceof User && $utilizador->ehSuperAdminDaPlataforma()) {
                return $next($request);
            }

            if (! $utilizador->empresa_id) {
                Log::warning('Utilizador autenticado sem empresa associada.', [
                    'utilizador_id' => $utilizador->id,
                ]);

                throw new TenantNaoEncontradoException;
            }

            $this->tenantManager->set($utilizador->empresa_id);

            if ($registrar !== null) {
                $registrar->setPermissionsTeamId($utilizador->empresa_id);
            }

            // Política central: todos os módulos que usam o middleware tenant
            // exigem 2FA, sem duplicar verificações nos módulos individuais.
            if ($utilizador instanceof User
                && $utilizador->empresa?->exigeDoisFatores()
                && ! $utilizador->temDoisFatoresAtivos()
                && ! $request->routeIs(
                    'core.seguranca.index',
                    'core.seguranca.2fa.*',
                    'core.seguranca.palavra-passe',
                    'core.seguranca.sessoes.*',
                    'core.logout',
                )) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    abort(403, 'A empresa exige a verificação em dois passos.');
                }

                return redirect()->route('core.seguranca.index')
                    ->with('erro', 'A tua empresa exige a verificação em dois passos. Ativa-a para continuares.');
            }

            return $next($request);
        } finally {
            // Limpa mesmo quando o controller lança exceção ou devolve cedo.
            $this->tenantManager->clear();

            if ($registrar !== null) {
                $registrar->setPermissionsTeamId(null);
            }
        }
    }

    /**
     * Fecha o acesso já neste pedido: 403 para a API; logout + sessão invalidada
     * + volta ao login com a mensagem, para pedidos web.
     */
    protected function terminarSessao(Request $request, string $mensagemApi, string $mensagemWeb): Response
    {
        // Pedidos de API (guard sanctum) não têm sessão nem logout().
        if ($request->expectsJson() || $request->is('api/*')) {
            abort(403, $mensagemApi);
        }

        Auth::logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('core.login')->withErrors([
            'email' => $mensagemWeb,
        ]);
    }

    protected function emailPorVerificar(object $utilizador): bool
    {
        return (bool) config('core.auth.exigir_email_verificado', false)
            && $utilizador instanceof MustVerifyEmail
            && ! $utilizador->hasVerifiedEmail();
    }
}
