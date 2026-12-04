<?php

namespace Modules\Atelier\Http\Requests;

use Modules\Core\Support\Acesso;

use Illuminate\Foundation\Http\FormRequest;

class GerarFaturaFinalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Acesso::pode($this->user(), 'atelier.pedidos.financeiro');
    }

    public function rules(): array
    {
        return [
            'observacoes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
