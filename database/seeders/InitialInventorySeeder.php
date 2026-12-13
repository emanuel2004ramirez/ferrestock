<?php

namespace Database\Seeders;

use App\FerreStock\BinService;
use App\FerreStock\Decimal;
use App\FerreStock\Inventory;
use App\FerreStock\PurchaseService;
use App\Models\Location;
use App\Models\Movement;
use App\Models\Product;
use App\Models\Provider;
use App\Models\PurchaseLine;
use App\Models\Stock;
use App\Models\StorageBin;
use Database\Seeders\Concerns\SeedsBusinessData;
use Illuminate\Database\Seeder;

/**
 * Existencias iniciales mediante compras recibidas, que es donde el sistema registra el costo.
 * Un producto con cualquier saldo o movimiento previo no se toca.
 */
class InitialInventorySeeder extends Seeder
{
    use SeedsBusinessData;

    private const LOCATIONS = ['TDA-001', 'BOD-001', 'BOD-002'];

    public function run(PurchaseService $purchases, Inventory $inventory, BinService $bins): void
    {
        $this->ensureDemoAllowed();
        $rows = require database_path('seeders/data/products.php');

        $this->asAdmin(function () use ($rows, $purchases, $inventory, $bins): void {
            $locations = Location::whereIn('code', self::LOCATIONS)->where('active', true)->pluck('id', 'code');
            $products = Product::where('active', true)->get()->keyBy('sku');
            $providers = Provider::where('active', true)->pluck('id', 'code');
            $used = Stock::withTrashed()->pluck('product_id')->merge(Movement::pluck('product_id'))->flip();

            $orders = [];
            $new = [];
            foreach ($rows as $row) {
                $product = $products->get($row[0]);
                if ($product === null || $used->has($product->id)) {
                    continue;
                }
                $total = Decimal::ZERO;
                foreach (self::LOCATIONS as $index => $code) {
                    if ($row[8][$index] !== null && $locations->has($code)) {
                        $new[] = [$product, $locations[$code], $row[8][$index], $row[9][$index]];
                        $total = Decimal::add($total, $row[8][$index]);
                    }
                }
                $provider = $providers->get(sprintf('PRV-%03d', $row[10][0]));
                if ($total !== Decimal::ZERO && $provider === null) {
                    $this->warn("{$row[0]}: su proveedor principal no está activo; queda sin existencias.");
                    $new = array_values(array_filter($new, fn (array $entry) => $entry[0]->id !== $product->id));
                } elseif ($total !== Decimal::ZERO) {
                    $orders[$provider][$product->id] = ['product_id' => $product->id, 'quantity' => $total, 'unit_cost' => $row[5]];
                }
            }

            foreach ($orders as $provider => $items) {
                $purchase = $purchases->draft($provider, array_values($items));
                $purchases->approve($purchase);
                $lines = PurchaseLine::where('purchase_id', $purchase)->pluck('id', 'product_id');
                foreach ($locations as $location) {
                    $quantities = [];
                    foreach ($new as [$product, $at, $quantity]) {
                        if ($at === $location && isset($items[$product->id]) && $quantity !== '0') {
                            $quantities[$lines[$product->id]] = $quantity;
                        }
                    }
                    if ($quantities !== []) {
                        $purchases->receive($purchase, $location, $quantities, "seed.stock.{$purchase}.{$location}");
                    }
                }
            }

            $positions = StorageBin::whereIn('location_id', $locations->values())->orderBy('code')->get()->groupBy('location_id');
            foreach ($new as [$product, $location, $quantity, $minimum]) {
                $inventory->minimum($product->id, $location, $minimum);
                if ($quantity === '0' || ! $positions->has($location)) {
                    continue;
                }
                // Cada categoría ocupa su pasillo; los productos se reparten entre las posiciones de ese pasillo.
                $aisle = ['A', 'B', 'C'][$product->category_id % 3];
                $shelf = $positions[$location]->filter(fn (StorageBin $bin) => str_starts_with($bin->code, $aisle.'-'))->values();
                if ($shelf->isNotEmpty()) {
                    $bins->move($product->id, $location, null, $shelf[$product->id % $shelf->count()]->id, $quantity, "seed.bin.{$product->id}.{$location}");
                }
            }
        });
    }
}
