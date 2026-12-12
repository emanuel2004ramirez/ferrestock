<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->active && ($user->role === 'admin' || ($user->role === 'warehouse'
            && $this->routeIs('*purchases.index', '*purchases.show', '*purchases.receive')));
    }

    protected function prepareForValidation(): void
    {
        if ($this->hasHeader('Idempotency-Key')) {
            $this->merge(['request_key' => $this->header('Idempotency-Key')]);
        }
        if (! $this->is('api/*') && is_array($this->input('quantities'))) {
            $this->merge(['quantities' => array_filter($this->input('quantities'), fn ($value) => $value !== null && $value !== '')]);
        }
    }

    public function rules(): array
    {
        $id = ['required', 'integer', 'min:1'];
        $quantity = ['required', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'];
        $key = ['request_key' => ['required', 'string', 'max:128']];

        return match (true) {
            $this->routeIs('*purchases.store', '*purchases.update') => [
                'provider_id' => $id, 'items' => ['required', 'array', 'min:1'],
                'items.*' => ['required', 'array:product_id,presentation_id,quantity,unit_cost'],
                'items.*.product_id' => $id, 'items.*.presentation_id' => ['nullable', 'integer', 'min:1'],
                'items.*.quantity' => $quantity, 'items.*.unit_cost' => ['required', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/D'],
            ],
            $this->routeIs('*purchases.receive') => $key + ['location_id' => $id, 'quantities' => ['required', 'array', 'min:1', function ($attribute, $values, $fail): void {
                foreach (array_keys((array) $values) as $line) {
                    if (! is_int($line) || $line < 1) {
                        $fail('Cada cantidad debe identificar una línea de compra.');

                        return;
                    }
                }
            }], 'quantities.*' => $quantity],
            $this->routeIs('*purchases.cancel', '*purchases.reverse') => $key + ['reason' => ['required', 'string', 'max:190']],
            $this->routeIs('*purchases.index') => ['q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'in:draft,approved,received,cancelled'], 'page' => ['sometimes', 'integer', 'min:1']],
            default => [],
        };
    }
}
