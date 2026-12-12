<?php

namespace App\FerreStock;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

final class ProductImage
{
    public static function rules(): array
    {
        return ['sometimes', 'file', 'image', 'mimes:jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:'.config('filesystems.product_image_kb')];
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk(config('filesystems.product_disk'))->url($path) : null;
    }

    public static function replace(Product $product, mixed $image): void
    {
        Validator::make(['image' => $image], ['image' => self::rules()])->validate();
        RuleViolation::ensure($image instanceof UploadedFile && @getimagesize($image->getRealPath()) !== false, 'Imagen inválida.');
        $disk = Storage::disk(config('filesystems.product_disk'));
        $old = $product->image_path;
        $path = $disk->putFile('products', $image, 'public');
        RuleViolation::ensure(is_string($path), 'No se pudo almacenar la imagen.');
        DB::afterRollBack(fn () => $disk->delete($path));
        if ($old) {
            DB::afterCommit(function () use ($disk, $old): void {
                try {
                    if (! $disk->delete($old)) {
                        logger()->warning('No se pudo retirar la imagen anterior.', ['path' => $old]);
                    }
                } catch (\Throwable $error) {
                    report($error);
                }
            });
        }
        $product->image_path = $path;
    }
}
