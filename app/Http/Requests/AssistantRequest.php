<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssistantRequest extends FormRequest
{
    /**
     * Todo usuario activo con rol puede conversar; las herramientas que ve y ejecuta dependen de su rol.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->active && in_array($this->user()->role, ['admin', 'cashier', 'warehouse'], true);
    }

    public function messages(): array
    {
        return [
            'message.required' => 'Escribe tu consulta.',
            'message.max' => 'La consulta admite hasta :max caracteres.',
            'token.required' => 'Falta la propuesta que se quiere confirmar.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return match (true) {
            $this->routeIs('*assistant.message') => ['message' => ['required', 'string', 'max:'.config('assistant.limits.message_length')]],
            $this->routeIs('*assistant.confirm') => ['token' => ['required', 'string', 'size:40', 'alpha_num']],
            default => [],
        };
    }
}
