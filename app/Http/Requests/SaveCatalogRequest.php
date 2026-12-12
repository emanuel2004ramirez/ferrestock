<?php

namespace App\Http\Requests;

use App\FerreStock\ProductImage;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCatalogRequest extends FormRequest
{
    public function rules(): array
    {
        $requiredOnCreate = $this->isMethod('POST') ? 'required' : 'sometimes';
        $catalog = $this->route('catalog');
        if ($catalog === 'producto-proveedor') {
            return [
                'product_id' => [$requiredOnCreate, 'integer', 'min:1'],
                'provider_id' => [$requiredOnCreate, 'integer', 'min:1'],
                'supplier_sku' => ['sometimes', 'nullable', 'string', 'max:190'],
            ];
        }

        $contact = [
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:190'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
        ];
        $rules = [
            $catalog === 'productos' ? 'sku' : 'code' => [$requiredOnCreate, 'string', 'max:190'],
            'name' => [$requiredOnCreate, 'string', 'max:190'],
            'active' => ['sometimes', 'boolean'],
        ];

        return $rules + match ($catalog) {
            'clientes' => $contact + ['kind' => [$requiredOnCreate, Rule::in(array_keys(Customer::KINDS))]],
            'proveedores' => $contact,
            'productos' => [
                'image' => ProductImage::rules(),
                'unit_id' => [$requiredOnCreate, 'integer', 'min:1'],
                'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
                'brand_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
                'price' => [$requiredOnCreate, 'filled'],
                'description' => ['sometimes', 'nullable', 'string', 'max:4000'],
            ],
            'presentaciones' => [
                'barcode' => ['sometimes', 'nullable', 'string', 'max:64'],
                'product_id' => [$requiredOnCreate, 'integer', 'min:1'],
                'factor' => [$requiredOnCreate, 'filled'],
                'fractional' => [$requiredOnCreate, 'boolean'],
            ],
            'unidades' => ['fractional' => [$requiredOnCreate, 'boolean']],
            'ubicaciones' => [
                'kind' => [$requiredOnCreate, 'in:store,warehouse'],
                'address' => ['sometimes', 'nullable', 'string', 'max:4000'],
            ],
            default => [],
        };
    }

    public function attributes(): array
    {
        return ['code' => 'código', 'name' => 'nombre', 'active' => 'estado', 'fractional' => 'divisibilidad', 'kind' => 'tipo', 'address' => 'dirección', 'sku' => 'SKU', 'unit_id' => 'unidad base', 'category_id' => 'categoría', 'brand_id' => 'marca', 'price' => 'precio', 'description' => 'descripción', 'product_id' => 'producto', 'factor' => 'factor de conversión', 'tax_id' => 'RTN o identificación fiscal', 'email' => 'correo electrónico', 'provider_id' => 'proveedor', 'supplier_sku' => 'código del proveedor'];
    }
}
