<?php

namespace Modules\Core\Http\Resources\Api;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representação pública e estável do resumo da empresa na API v1.
 *
 * Mantém a lista de campos explícita para não expor atributos internos
 * quando o modelo Empresa ganhar novas colunas.
 */
class EmpresaResumoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'nome_comercial' => $this->nome_comercial,
            'nif' => $this->nif,
            'estado_subscricao' => $this->estado_subscricao,
            'subscricao_expira_em' => $this->subscricao_expira_em?->toISOString(),
        ];
    }
}
