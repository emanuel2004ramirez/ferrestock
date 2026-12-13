<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Entradas del catálogo público: no requieren sesión.
 */
class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $quantity = ['required', 'regex:/^\d{1,10}(?:\.\d{1,4})?$/D'];
        $contact = [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s\-()]{8,}$/D'],
            'note' => ['nullable', 'string', 'max:500'],
        ];

        return match (true) {
            $this->routeIs('store.catalog', 'api.store.products') => [
                'q' => ['nullable', 'string', 'max:120'],
                'category' => ['nullable', 'integer', 'min:1'],
                'brand' => ['nullable', 'integer', 'min:1'],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
            $this->routeIs('store.add') => ['product_id' => ['required', 'integer', 'min:1'], 'quantity' => $quantity],
            $this->routeIs('store.update') => ['quantities' => ['required', 'array', 'max:50'], 'quantities.*' => $quantity],
            $this->routeIs('store.submit') => $contact,
            default => $contact + [
                'items' => ['required', 'array', 'min:1', 'max:50'],
                'items.*' => ['required', 'array:product_id,quantity'],
                'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
                'items.*.quantity' => $quantity,
            ],
        };
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Escriba su nombre.',
            'phone.required' => 'Escriba un teléfono para responderle.',
            'phone.regex' => 'Escriba un teléfono válido, por ejemplo 9999-9999.',
            'quantity.required' => 'Indique la cantidad.',
            'quantity.regex' => 'Use una cantidad con hasta cuatro decimales.',
            'quantities.*.regex' => 'Use una cantidad con hasta cuatro decimales.',
            'items.*.product_id.distinct' => 'No repita productos en la lista.',
            'max' => 'El campo :attribute admite hasta :max caracteres.',
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nombre', 'phone' => 'teléfono', 'note' => 'comentario', 'q' => 'búsqueda'];
    }
}
