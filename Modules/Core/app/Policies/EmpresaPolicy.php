<?php

namespace Modules\Core\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

/**
 * Nível "recurso específico": a empresa que o utilizador quer ver/alterar.
 * Empresa não usa TenantScope, por isso o route model binding NÃO a filtra:
 * esta Policy é a barreira entre empresas (e exige a permissão).
 */
final class EmpresaPolicy
{
    public function gerir(User $utilizador, Empresa $empresa): Response
    {
        if ((int) $empresa->id !== (int) $utilizador->empresa_id) {
            return Response::deny('Não tens acesso a esta empresa.');
        }

        return Acesso::pode($utilizador, PapeisCore::EMPRESA_GERIR)
            ? Response::allow()
            : Response::deny('Só um administrador pode ver as definições da empresa.');
    }
}
