<?php

namespace Database\Seeders;

use App\FerreStock\Catalog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\Unit;
use Database\Seeders\Concerns\SeedsBusinessData;
use Illuminate\Database\Seeder;

/** Productos ilustrativos con sus presentaciones y códigos de barras internos. */
class ProductSeeder extends Seeder
{
    use SeedsBusinessData;

    public function run(Catalog $catalog): void
    {
        $this->ensureDemoAllowed();
        $rows = require database_path('seeders/data/products.php');
        $categoryCodes = array_keys((require database_path('seeders/data/catalogs.php'))['categories']);

        $this->asAdmin(function () use ($catalog, $rows, $categoryCodes): void {
            $categories = Category::where('active', true)->pluck('id', 'code');
            $brands = Brand::where('active', true)->pluck('id', 'code');
            $units = Unit::where('active', true)->get()->keyBy('code');
            $existing = Product::withTrashed()->pluck('sku')->flip();

            foreach ($rows as [$sku, $brand, $unitCode, $name, $description, , $price, $packs]) {
                if ($existing->has($sku)) {
                    continue;
                }
                [$categoryCode, $number] = explode('-', $sku);
                $unit = $units->get($unitCode);
                if ($unit === null || ! $categories->has($categoryCode) || ! $brands->has($brand)) {
                    $this->warn("{$sku}: su unidad, categoría o marca no está activa; se omite.");

                    continue;
                }
                $product = $catalog->save(Product::class, [
                    'sku' => $sku, 'name' => $name, 'description' => $description, 'price' => $price,
                    'unit_id' => $unit->id, 'category_id' => $categories[$categoryCode], 'brand_id' => $brands[$brand],
                ]);

                foreach ($packs as $index => $pack) {
                    [$packName, $factor] = $index === 0 ? [$pack, '1'] : $pack;
                    $barcode = self::barcode(array_search($categoryCode, $categoryCodes, true) + 1, (int) $number, $index);
                    if (Presentation::withTrashed()->where('barcode', $barcode)->exists()) {
                        $this->warn("{$sku}: el código {$barcode} ya está en uso; la presentación queda sin código.");
                        $barcode = null;
                    }
                    $catalog->save(Presentation::class, [
                        'product_id' => $product, 'code' => $index === 0 ? $unitCode : 'X'.$factor, 'name' => $packName,
                        'factor' => $factor, 'fractional' => $index === 0 && $unit->fractional, 'barcode' => $barcode,
                    ]);
                }
            }
        });
    }

    /** EAN-13 con prefijo 20, reservado para uso interno de comercios. */
    public static function barcode(int $category, int $number, int $presentation): string
    {
        $digits = '20'.sprintf('%02d%03d%05d', $category, $number, $presentation);
        $sum = 0;
        foreach (str_split(strrev($digits)) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 3 : 1);
        }

        return $digits.((10 - $sum % 10) % 10);
    }
}
