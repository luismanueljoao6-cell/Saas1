<?php

namespace Modules\Atelier\Http\Requests;

use Modules\Core\Support\Acesso;

use Illuminate\Foundation\Http\FormRequest;

class AtualizarEstadoProvaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Acesso::pode($this->user(), 'atelier.provas.gerir');
    }

    public function rules(): array
    {
        return [
            'estado' => ['required', 'string', 'in:agendada,confirmada,reagendada,concluida,falta'],
            'nova_data_hora_agendada' => ['nullable', 'date', 'after:now'],
            'notas' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
