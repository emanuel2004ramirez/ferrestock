<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isMethod('GET') || $this->user()?->can('manage-users');
    }

    protected function prepareForValidation(): void
    {
        if ($this->hasHeader('Idempotency-Key')) {
            $this->merge(['request_key' => $this->header('Idempotency-Key')]);
        }
    }

    public function rules(): array
    {
        $presence = $this->isMethod('GET') ? 'nullable' : 'required';
        $rules = [
            'product_id' => [$presence, 'integer', 'min:1'],
            'location_id' => [$presence, 'integer', 'min:1'],
        ];
        if ($this->isMethod('GET')) {
            return $rules + ['page' => ['sometimes', 'integer', 'min:1'], 'q' => ['nullable', 'string', 'max:120']];
        }
        $rules['quantity'] = ['required', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'];
        if ($this->routeIs('*inventory.adjust')) {
            $rules += [
                'kind' => ['required', 'in:initial,count,damage,loss,repair'],
                'reason' => ['required', 'string', 'max:190'],
                'request_key' => ['required', 'string', 'max:128'],
            ];
        }

        return $rules;
    }
}
