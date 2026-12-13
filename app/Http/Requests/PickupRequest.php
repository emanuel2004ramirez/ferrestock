<?php

namespace App\Http\Requests;

use App\FerreStock\DispatchQr;
use Illuminate\Foundation\Http\FormRequest;

class PickupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->active;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('token'))) {
            $this->merge(['token' => DispatchQr::normalize($this->input('token'))]);
        }
    }

    public function rules(): array
    {
        $token = ['token' => ['required', 'string', 'regex:/^(?:[a-f0-9]{64}|[0-9A-HJKMNP-TV-Z]{16})$/D']];
        $key = ['key' => ['required', 'string', 'max:128']];

        return match ($this->route()->getActionMethod()) {
            'createBin' => array_fill_keys(['aisle', 'shelf', 'level', 'position'], ['required', 'string', 'regex:/^[A-Za-z0-9]{1,16}$/D']),
            'move' => $key + ['from' => ['nullable', 'integer', 'min:1'], 'to' => ['nullable', 'integer', 'min:1'], 'quantity' => ['required', 'numeric']],
            'inspect' => $token,
            'confirm' => $token + $key + ['quantities' => ['required', 'array', 'min:1'], 'quantities.*' => ['required', 'numeric']],
            default => [],
        };
    }
}
