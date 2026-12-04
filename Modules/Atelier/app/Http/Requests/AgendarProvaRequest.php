<?php

namespace Modules\Atelier\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Core\Support\Acesso;

class AgendarProvaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Acesso::pode($this->user(), 'atelier.provas.gerir');
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', 'string', 'in:primeira,segunda,entrega'],
            'data_hora_agendada' => ['required', 'date', 'after:now'],
            'notas' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
