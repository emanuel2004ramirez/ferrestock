<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-users') && $this->user()->role === 'root';
    }

    public function rules(): array
    {
        return ['password' => ['required', 'string', 'min:12', 'max:72', 'confirmed']];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Ingresa la contraseña nueva.',
            'password.min' => 'La contraseña debe tener al menos 12 caracteres.',
            'password.max' => 'La contraseña no puede pasar de 72 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ];
    }

    /** El formulario también se abre en una ventana sobre el listado; los errores se muestran en su página. */
    protected function getRedirectUrl(): string
    {
        return route('users.edit', $this->route('user'));
    }
}
