<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['admin', 'cashier', 'warehouse'], true);
    }

    /**
     * Ignora las líneas en blanco o en cero del formulario y toma la clave de reintento del encabezado.
     */
    protected function prepareForValidation(): void
    {
        if ($this->hasHeader('Idempotency-Key')) {
            $this->merge(['request_key' => $this->header('Idempotency-Key')]);
        }
        if (is_array($this->input('quantities'))) {
            $this->merge(['quantities' => array_filter(
                $this->input('quantities'),
                fn ($value) => $value !== null && (! is_scalar($value) || ! preg_match('/^\s*0*(\.0*)?\s*$/', (string) $value)),
            )]);
        }
    }

    public function messages(): array
    {
        return [
            'quantities.required' => 'Indica la cantidad que se entrega de al menos un producto.',
            'quantities.min' => 'Indica la cantidad que se entrega de al menos un producto.',
            'quantities.*.regex' => 'Usa una cantidad con hasta cuatro decimales.',
            'request_key.required' => 'Falta el identificador de la entrega.',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        if ($this->routeIs('*dispatches.index')) {
            return [
                'location_id' => ['nullable', 'integer', 'min:1'],
                'status' => ['nullable', 'in:pending,preparing,ready,partial'],
                'q' => ['nullable', 'string', 'max:60'],
                'page' => ['sometimes', 'integer', 'min:1'],
            ];
        }

        if ($this->routeIs('*dispatches.deliver')) {
            return [
                'request_key' => ['required', 'string', 'max:128'],
                'quantities' => ['required', 'array', 'min:1', 'max:150'],
                'quantities.*' => ['required', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'],
            ];
        }

        return [];
    }
}
