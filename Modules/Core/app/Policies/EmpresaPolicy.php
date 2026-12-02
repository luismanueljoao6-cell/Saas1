<?php

namespace Modules\Core\Policies;

use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

final class EmpresaPolicy
{
    public function view(User $utilizador, Empresa $empresa): bool
    {
        return (int) $utilizador->empresa_id === (int) $empresa->id
            && Acesso::pode($utilizador, PapeisCore::EMPRESA_GERIR);
    }

    public function update(User $utilizador, Empresa $empresa): bool
    {
        return $this->view($utilizador, $empresa);
    }

    public function manageServices(User $utilizador, Empresa $empresa): bool
    {
        return (int) $utilizador->empresa_id === (int) $empresa->id
            && Acesso::pode($utilizador, PapeisCore::SERVICOS_GERIR);
    }
}
