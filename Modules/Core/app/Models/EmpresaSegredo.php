<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Traits\BelongsToTenant;

/**
 * Linha de um segredo de empresa. Só deve ser usada por SecretStorage: o
 * valor é um segredo e nunca sai em toArray()/toJson() ($hidden).
 */
class EmpresaSegredo extends Model
{
    use BelongsToTenant;

    protected $table = 'empresa_segredos';

    protected $fillable = [
        'empresa_id',
        'nome',
        'versao',
        'valor',
        'impressao',
        'ativo',
        'criado_por',
        'revogado_em',
    ];

    protected $hidden = ['valor'];

    protected function casts(): array
    {
        return [
            'versao' => 'integer',
            'valor' => 'encrypted',
            'ativo' => 'boolean',
            'revogado_em' => 'datetime',
        ];
    }
}
