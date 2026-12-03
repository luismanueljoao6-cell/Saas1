<?php

namespace Modules\Faturacao\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\User;
use Modules\Core\Traits\BelongsToTenant;

class NotaCreditoEvidenciaAdquirente extends Model
{
    use BelongsToTenant;

    protected $table = 'nota_credito_evidencias_adquirente';

    protected $fillable = [
        'empresa_id',
        'nota_credito_debito_id',
        'tipo_evento',
        'estado_conhecimento',
        'metodo',
        'ocorrido_em',
        'adquirente_nome',
        'adquirente_nif',
        'referencia_externa',
        'observacao',
        'ficheiro_caminho',
        'ficheiro_nome',
        'ficheiro_mime',
        'ficheiro_tamanho',
        'ficheiro_sha256',
        'registado_por',
    ];

    protected function casts(): array
    {
        return [
            'ocorrido_em' => 'datetime',
            'ficheiro_tamanho' => 'integer',
        ];
    }

    public function registadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registado_por');
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaCreditoDebito::class, 'nota_credito_debito_id');
    }
}
