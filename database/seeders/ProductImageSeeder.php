<?php

namespace Database\Seeders;

use App\FerreStock\Catalog;
use App\FerreStock\RuleViolation;
use App\Models\Product;
use Database\Seeders\Concerns\SeedsBusinessData;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Copia al disco de productos las fotografías incluidas en el repositorio. No usa Internet. */
class ProductImageSeeder extends Seeder
{
    use SeedsBusinessData;

    public function run(Catalog $catalog): void
    {
        $this->ensureDemoAllowed();
        $folder = database_path('seeders/assets/products');
        $manifest = json_decode((string) file_get_contents($folder.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $disk = Storage::disk(config('filesystems.product_disk'));

        $this->asAdmin(function () use ($catalog, $folder, $manifest, $disk): void {
            foreach ($manifest['images'] as $image) {
                $product = Product::where('sku', $image['sku'])->first();
                if ($product === null || ($product->image_path && $disk->exists($product->image_path))) {
                    continue;
                }
                try {
                    $file = new UploadedFile($folder.'/'.$image['file'], $image['file'], 'image/webp', test: true);
                    $catalog->save(Product::class, ['image' => $file], $product->id);
                } catch (RuleViolation $exception) {
                    $this->warn("{$image['sku']}: {$exception->getMessage()}");
                }
            }
        });
    }
}
