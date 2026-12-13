<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Las cuentas root solo las modifica root.
        return $this->user()->can('manage-users')
            && ($this->route('user')?->role !== 'root' || $this->user()->role === 'root');
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(array_keys($this->user()->assignableRoles()))],
            'active' => ['required', 'boolean'],
        ];
    }
}
