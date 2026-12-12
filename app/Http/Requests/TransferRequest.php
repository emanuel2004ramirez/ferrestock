<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransferRequest extends FormRequest
{
    /**
     * La caja no opera traslados. Solicitar, cancelar y resolver diferencias es del administrador;
     * el permiso por ubicación lo verifica TransferService.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->active) {
            return false;
        }

        return $user->role === 'admin' || ($user->role === 'warehouse'
            && ! $this->routeIs('*transfers.store', '*transfers.difference', '*transfers.cancel'));
    }

    /**
     * Toma la clave de reintento del encabezado e ignora las cantidades en blanco o en cero del formulario.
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
            'items.required' => 'Agrega al menos un producto al traslado.',
            'items.*.product_id.distinct' => 'Un producto solo puede aparecer una vez en el traslado.',
            'items.*.quantity.regex' => 'Usa una cantidad mayor que cero con hasta cuatro decimales.',
            'destination_id.different' => 'El destino debe ser distinto del origen.',
            'quantities.required' => 'Indica la cantidad de al menos un producto.',
            'quantities.min' => 'Indica la cantidad de al menos un producto.',
            'quantities.*.regex' => 'Usa una cantidad con hasta cuatro decimales.',
            'request_key.required' => 'Falta el identificador de la operación.',
            'reason.required' => 'Indica el motivo.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = ['required', 'integer', 'min:1'];
        $key = ['request_key' => ['required', 'string', 'max:128']];
        $quantity = ['required', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'];
        $lines = ['required', 'array', 'min:1', 'max:150', function ($attribute, $values, $fail): void {
            foreach (array_keys((array) $values) as $line) {
                if (! is_int($line) || $line < 1) {
                    $fail('Cada cantidad debe identificar una línea del traslado.');

                    return;
                }
            }
        }];

        return match (true) {
            $this->routeIs('*transfers.index') => [
                'location_id' => ['nullable', 'integer', 'min:1'],
                'status' => ['nullable', 'in:requested,preparing,dispatched,partial,received,closed_with_difference,cancelled'],
                'q' => ['nullable', 'string', 'max:60'],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
            $this->routeIs('*transfers.store') => $key + [
                'origin_id' => $id,
                'destination_id' => [...$id, 'different:origin_id'],
                'items' => ['required', 'array', 'min:1', 'max:150'],
                'items.*' => ['required', 'array:product_id,quantity'],
                'items.*.product_id' => [...$id, 'distinct'],
                'items.*.quantity' => $quantity,
            ],
            $this->routeIs('*transfers.prepare', '*transfers.ship', '*transfers.cancel') => $key,
            $this->routeIs('*transfers.receive') => $key + ['quantities' => $lines, 'quantities.*' => $quantity],
            $this->routeIs('*transfers.difference') => $key + [
                'kind' => ['required', 'in:return,loss'],
                'reason' => ['required', 'string', 'max:190'],
                'quantities' => $lines,
                'quantities.*' => $quantity,
            ],
            default => [],
        };
    }
}
