<?php

namespace App\Http\Requests;

use App\Models\QuoteRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Atención de las solicitudes del catálogo por caja o administración.
 */
class QuoteRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && $this->user()->hasRole('admin', 'cashier');
    }

    public function rules(): array
    {
        return match (true) {
            $this->routeIs('*quote-requests.index') => [
                'q' => ['nullable', 'string', 'max:120'],
                'status' => ['nullable', Rule::in(array_keys(QuoteRequest::STATUSES))],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
            $this->routeIs('*quote-requests.quote') => [
                'customer_id' => ['nullable', 'integer', 'min:1'],
                'valid_until' => ['required', 'date_format:Y-m-d'],
            ],
            default => [],
        };
    }

    public function messages(): array
    {
        return ['valid_until.required' => 'Indica hasta qué fecha es válida la cotización.'];
    }
}
