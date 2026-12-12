<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['admin', 'cashier'], true);
    }

    protected function prepareForValidation(): void
    {
        if ($this->hasHeader('Idempotency-Key')) {
            $this->merge(['request_key' => $this->header('Idempotency-Key')]);
        }
        if (is_array($this->input('allocations'))) {
            $this->merge(['allocations' => array_map(fn ($row) => is_array($row) ? array_filter($row, fn ($value) => $value !== null && $value !== '') : $row, $this->input('allocations'))]);
        }
    }

    public function messages(): array
    {
        return [
            'allocations.required' => 'Indica de dónde se entregará cada producto.',
            'allocations.array' => 'Revisa la distribución de los productos.',
            'allocations.*.required' => 'Asigna una cantidad a la tienda, a la bodega o a ambas.',
            'allocations.*.array' => 'Revisa las ubicaciones de este producto.',
            'allocations.*.*.required' => 'Indica la cantidad que se reservará.',
            'allocations.*.*.regex' => 'Usa una cantidad con hasta cuatro decimales.',
            'items.required' => 'Agrega al menos un producto a la venta.',
            'items.array' => 'Revisa los productos de la venta.',
            'items.max' => 'La venta admite hasta 150 líneas.',
            'items.*.array' => 'Revisa los datos del producto.',
            'items.*.required' => 'Completa los datos del producto.',
            'items.*.quantity.regex' => 'Usa una cantidad con hasta cuatro decimales.',
            'required' => 'Completa el campo :attribute.',
            'integer' => 'Selecciona una opción válida para :attribute.',
            'min' => 'Selecciona una opción válida para :attribute.',
            'regex' => 'Ingresa un importe válido con hasta dos decimales.',
            'string' => 'Revisa el valor de :attribute.',
            'max' => 'El campo :attribute admite hasta :max caracteres.',
            'immediate.boolean' => 'Revisa la opción de entrega inmediata.',
            'sale.prohibits' => 'Abre una sola venta o cotización a la vez.',
        ];
    }

    public function attributes(): array
    {
        return [
            'customer_id' => 'cliente',
            'items.*.product_id' => 'producto',
            'items.*.presentation_id' => 'presentación',
            'items.*.quantity' => 'cantidad',
            'request_key' => 'identificador del cobro',
            'sale' => 'venta',
            'quote' => 'cotización',
            'q' => 'búsqueda',
        ];
    }

    public function rules(): array
    {
        $id = ['required', 'integer', 'min:1'];
        $quantity = ['required', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'];
        $money = ['nullable', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/D'];

        return match (true) {
            $this->routeIs('*pos.index') => [
                'sale' => ['sometimes', 'integer', 'min:1', 'prohibits:quote'],
                'quote' => ['sometimes', 'integer', 'min:1'],
                'q' => ['nullable', 'string', 'max:120'],
            ],
            $this->routeIs('*pos.store', '*pos.update') => [
                'customer_id' => $id, 'items' => ['required', 'array', 'max:150'],
                'items.*' => ['required', 'array:product_id,presentation_id,quantity'],
                'items.*.product_id' => $id, 'items.*.presentation_id' => ['nullable', 'integer', 'min:1'],
                'items.*.quantity' => $quantity,
            ],
            default => [
                'request_key' => ['required', 'string', 'max:128'],
                'immediate' => ['sometimes', 'boolean'],
                'allocations' => ['required', 'array'],
                'allocations.*' => ['required', 'array'],
                'allocations.*.*' => $quantity,
                'cash' => $money, 'card' => $money, 'transfer' => $money, 'other' => $money,
            ]
        };
    }
}
