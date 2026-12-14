<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-users');
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(array_keys(User::ROLES))],
            'active' => ['nullable', 'boolean'],
            'action' => ['nullable', Rule::in(['bootstrapped', 'created', 'access_changed', 'password_reset'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
