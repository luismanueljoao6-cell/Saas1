<?php

namespace Modules\Faturacao\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representação pública mínima de uma fatura na API.
 *
 * Não expõe hash, snapshot fiscal, observações, NIF, contactos ou dados internos.
 */
class FaturaResumoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo_documento' => $this->tipo_documento,
            'numero_documento' => $this->numero_documento,
            'data_emissao' => $this->data_emissao?->toDateString(),
            'estado' => $this->estado,
            'valor_total' => $this->valor_total,
            'moeda' => $this->moeda,
            'cliente' => [
                'nome' => $this->cliente?->nome,
            ],
        ];
    }
}
