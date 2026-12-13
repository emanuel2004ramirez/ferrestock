<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Unit;
use Database\Seeders\Concerns\SeedsBusinessData;
use Illuminate\Database\Seeder;

/** Unidades, categorías, marcas y el cliente de mostrador. */
class CatalogSeeder extends Seeder
{
    use SeedsBusinessData;

    public function run(): void
    {
        $data = require database_path('seeders/data/catalogs.php');

        $this->asAdmin(function () use ($data): void {
            foreach ($data['units'] as [$code, $name, $fractional]) {
                $this->ensureRecord(Unit::class, compact('code', 'name', 'fractional'));
                $unit = Unit::withTrashed()->where('code', $code)->first();
                if ($unit->fractional !== $fractional) {
                    $this->warn("La unidad {$code} ya existía con otra divisibilidad; no se modificó.");
                }
            }
            foreach ([Category::class => $data['categories'], Brand::class => $data['brands']] as $model => $rows) {
                foreach ($rows as $code => $name) {
                    $this->ensureRecord($model, ['code' => (string) $code, 'name' => $name]);
                }
            }
            if (! Customer::withTrashed()->where('kind', 'counter')->exists()) {
                $this->ensureRecord(Customer::class, ['code' => 'CLI-001', 'name' => 'Cliente de mostrador', 'kind' => 'counter']);
            }
        });
    }
}
