<?php

namespace Database\Seeders;

use App\FerreStock\Catalog;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductProvider;
use App\Models\Provider;
use Database\Seeders\Concerns\SeedsBusinessData;
use Illuminate\Database\Seeder;

/** Proveedores y clientes ficticios, y los proveedores de cada producto. */
class PartnerSeeder extends Seeder
{
    use SeedsBusinessData;

    public function run(Catalog $catalog): void
    {
        $this->ensureDemoAllowed();
        $partners = require database_path('seeders/data/partners.php');
        $rows = require database_path('seeders/data/products.php');

        $this->asAdmin(function () use ($catalog, $partners, $rows): void {
            $providers = [];
            foreach ($partners['providers'] as $code => $name) {
                $providers[$code] = $this->ensureRecord(Provider::class, [
                    'code' => $code, 'name' => $name, 'email' => 'ventas.'.strtolower(str_replace('-', '', $code)).'@example.test',
                ]);
            }
            foreach ($partners['customers'] as [$code, $name, $kind]) {
                $this->ensureRecord(Customer::class, [
                    'code' => $code, 'name' => $name, 'kind' => $kind, 'email' => strtolower($code).'@example.test',
                ]);
            }

            $products = Product::where('active', true)->pluck('id', 'sku');
            foreach ($rows as $row) {
                $product = $products->get($row[0]);
                foreach ($row[10] as $number) {
                    $code = sprintf('PRV-%03d', $number);
                    $provider = $providers[$code] ?? null;
                    if ($product === null || $provider === null
                        || ProductProvider::withTrashed()->where('product_id', $product)->where('provider_id', $provider)->exists()) {
                        continue;
                    }
                    $catalog->save(ProductProvider::class, [
                        'product_id' => $product, 'provider_id' => $provider, 'supplier_sku' => str_replace('-', '', $code).'-'.$row[0],
                    ]);
                }
            }
        });
    }
}
