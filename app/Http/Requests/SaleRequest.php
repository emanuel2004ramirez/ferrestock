<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaleRequest extends FormRequest
{
    /**
     * Caja consulta y reasigna; cancelar pendientes, anular y devolver es de administración.
     * Los servicios repiten esta verificación.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->active) {
            return false;
        }

        return $user->role === 'admin' || ($user->role === 'cashier'
            && $this->routeIs('*sales.index', '*sales.show', '*sales.reassign'));
    }

    /**
     * Toma la clave de reintento del encabezado e ignora las cantidades en blanco o en cero del formulario.
     */
    protected function prepareForValidation(): void
    {
        if ($this->hasHeader('Idempotency-Key')) {
            $this->merge(['request_key' => $this->header('Idempotency-Key')]);
        }
        $blank = fn ($value) => $value === null || (is_scalar($value) && preg_match('/^\s*0*(\.0*)?\s*$/', (string) $value));
        if (is_array($this->input('quantities'))) {
            $this->merge(['quantities' => array_filter($this->input('quantities'), fn ($value) => ! $blank($value))]);
        }
        if (is_array($this->input('items'))) {
            $this->merge(['items' => array_values(array_filter($this->input('items'), fn ($item) => ! is_array($item) || ! $blank($item['quantity'] ?? null)))]);
        }
    }

    public function messages(): array
    {
        return [
            'request_key.required' => 'Falta el identificador de la operación.',
            'reason.required' => 'Indica el motivo.',
            'quantities.required' => 'Indica la cantidad de al menos una reserva.',
            'quantities.min' => 'Indica la cantidad de al menos una reserva.',
            'quantities.*.regex' => 'Usa una cantidad con hasta cuatro decimales.',
            'items.required' => 'Indica al menos un producto a devolver.',
            'items.min' => 'Indica al menos un producto a devolver.',
            'items.*.quantity.regex' => 'Usa una cantidad con hasta cuatro decimales.',
            'items.*.condition.in' => 'Indica si la mercancía devuelta está apta o dañada.',
            'refund.regex' => 'Ingresa un importe válido con hasta dos decimales.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = ['required', 'integer', 'min:1'];
        $key = ['request_key' => ['required', 'string', 'max:128']];
        $reason = ['reason' => ['required', 'string', 'max:190']];
        $quantity = ['required', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'];

        return match (true) {
            $this->routeIs('*sales.index') => [
                'status' => ['nullable', 'in:confirmed,voided'],
                'q' => ['nullable', 'string', 'max:60'],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
            $this->routeIs('*sales.reassign') => $key + ['reservation_id' => $id, 'destination_id' => $id, 'quantity' => $quantity],
            $this->routeIs('*sales.cancel-pending') => $key + $reason + [
                'quantities' => ['required', 'array', 'min:1', 'max:150', function ($attribute, $values, $fail): void {
                    foreach (array_keys((array) $values) as $reservation) {
                        if (! is_int($reservation) || $reservation < 1) {
                            $fail('Cada cantidad debe identificar una reserva de la venta.');

                            return;
                        }
                    }
                }],
                'quantities.*' => $quantity,
            ],
            $this->routeIs('*sales.void') => $key + $reason,
            $this->routeIs('*sales.return') => $key + $reason + [
                'delivery_id' => $id,
                'location_id' => $id,
                'refund' => ['nullable', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/D'],
                'items' => ['required', 'array', 'min:1', 'max:150'],
                'items.*' => ['required', 'array:delivery_line_id,quantity,condition'],
                'items.*.delivery_line_id' => [...$id, 'distinct'],
                'items.*.quantity' => $quantity,
                'items.*.condition' => ['required', 'in:fit,damaged'],
            ],
            default => [],
        };
    }
}
