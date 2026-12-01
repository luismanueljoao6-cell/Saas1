<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Traits\BelongsToTenant;

/**
 * Versão de um segredo de uma empresa. Usa sempre o SecretStorage: o valor
 * nunca sai em toArray()/JSON (está em $hidden) e fica cifrado na base de dados.
 */
class EmpresaSegredo extends Model
{
    use BelongsToTenant;

    protected $table = 'empresa_segredos';

    protected $fillable = ['empresa_id', 'nome', 'versao', 'valor', 'substituido_em'];

    protected $hidden = ['valor'];

    protected function casts(): array
    {
        return [
            'versao' => 'integer',
            'valor' => 'encrypted',
            'substituido_em' => 'datetime',
        ];
    }
}
