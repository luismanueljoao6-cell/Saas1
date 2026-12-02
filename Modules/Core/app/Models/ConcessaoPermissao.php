<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Traits\BelongsToTenant;
use Spatie\Permission\Models\Permission;

class ConcessaoPermissao extends Model
{
    use BelongsToTenant;

    protected $table = 'concessoes_permissoes';

    protected $fillable = [
        'empresa_id',
        'utilizador_id',
        'permissao_id',
        'concedida_por_id',
        'revogada_por_id',
        'ativa',
        'motivo',
        'concedida_em',
        'revogada_em',
    ];

    protected function casts(): array
    {
        return [
            'ativa' => 'boolean',
            'concedida_em' => 'datetime',
            'revogada_em' => 'datetime',
        ];
    }

    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilizador_id');
    }

    public function permissao(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permissao_id');
    }

    public function concedidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'concedida_por_id');
    }

    public function revogadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revogada_por_id');
    }
}
