<?php

namespace Modules\Atelier\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Core\Support\Acesso;

class RegistarSinalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Acesso::pode($this->user(), 'atelier.pedidos.financeiro');
    }

    public function rules(): array
    {
        return [
            'valor' => ['required', 'numeric', 'min:0.01'],
            'meio_pagamento' => ['required', 'string', 'in:dinheiro,transferencia,multicaixa,outro'],
        ];
    }
}
