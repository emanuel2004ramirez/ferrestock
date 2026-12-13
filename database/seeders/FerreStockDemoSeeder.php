<?php

namespace Database\Seeders;

use App\FerreStock\Actor;
use App\FerreStock\BinService;
use App\FerreStock\Catalog;
use App\FerreStock\DispatchService;
use App\FerreStock\Inventory;
use App\FerreStock\PurchaseService;
use App\FerreStock\QuoteService;
use App\FerreStock\ReturnService;
use App\FerreStock\RuleViolation;
use App\FerreStock\SaleService;
use App\FerreStock\TransferService;
use App\FerreStock\UserService;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DeliveryLine;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductProvider;
use App\Models\Provider;
use App\Models\PurchaseLine;
use App\Models\SaleLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FerreStockDemoSeeder extends Seeder
{
    public function run(Actor $actors, UserService $users, Catalog $catalog, Inventory $inventory, QuoteService $quotes,
        SaleService $sales, DispatchService $dispatches, PurchaseService $purchases, TransferService $transfers, ReturnService $returns): void
    {
        RuleViolation::ensure(app()->environment(['local', 'testing']), 'El escenario demo solo se ejecuta en local o testing.');

        DB::transaction(function () use ($actors, $users, $catalog, $inventory, $quotes, $sales, $dispatches, $purchases, $transfers, $returns) {
            DB::table('operation_mutex')->where('id', 1)->lockForUpdate()->first();
            if (Customer::withTrashed()->where('code', 'DEMO-MOSTRADOR')->exists()) {
                return;
            }

            $password = Str::random(40);
            $admin = User::whereIn('role', User::ADMIN_ROLES)->where('active', true)->oldest('id')->first()
                ?? $users->bootstrap('Administración demo', 'admin-demo@example.test', $password);
            $actors->as($admin, 'console', function () use ($actors, $users, $catalog, $inventory, $quotes, $sales, $dispatches, $purchases, $transfers, $returns, $password) {
                $cashier = $users->create('Caja demo', 'caja-demo@example.test', $password, 'cashier');
                $warehouseUser = $users->create('Bodega demo', 'bodega-demo@example.test', $password, 'warehouse');
                $shop = $catalog->save(Location::class, ['code' => 'DEMO-TDA', 'name' => 'Tienda central', 'kind' => 'store']);
                $warehouse = $catalog->save(Location::class, ['code' => 'DEMO-BOD', 'name' => 'Bodega externa', 'kind' => 'warehouse']);
                $catalog->save(LocationUser::class, ['location_id' => $warehouse, 'user_id' => $warehouseUser->id]);
                $customer = $catalog->save(Customer::class, ['code' => 'DEMO-MOSTRADOR', 'name' => 'Mostrador', 'kind' => 'counter']);
                $catalog->save(Customer::class, ['code' => 'DEMO-OBRA', 'name' => 'Constructora de ejemplo', 'kind' => 'business']);
                $provider = $catalog->save(Provider::class, ['code' => 'DEMO-PRO', 'name' => 'Distribuidora de ejemplo']);
                $category = $catalog->save(Category::class, ['code' => 'DEMO-CON', 'name' => 'Construcción']);
                $brand = $catalog->save(Brand::class, ['code' => 'DEMO-MAR', 'name' => 'Marca de ejemplo']);
                $bag = $catalog->save(Unit::class, ['code' => 'DEMO-BOL', 'name' => 'Bolsa', 'fractional' => false]);
                $meter = $catalog->save(Unit::class, ['code' => 'DEMO-M', 'name' => 'Metro', 'fractional' => true]);
                $cement = $catalog->save(Product::class, ['sku' => 'DEMO-CEM', 'name' => 'Cemento gris', 'price' => '180', 'unit_id' => $bag,
                    'category_id' => $category, 'brand_id' => $brand]);
                $hose = $catalog->save(Product::class, ['sku' => 'DEMO-MAN', 'name' => 'Manguera reforzada', 'price' => '28.50', 'unit_id' => $meter]);
                $catalog->save(Presentation::class, ['product_id' => $hose, 'code' => 'ROLLO', 'barcode' => 'FS-DEMO-ROLLO', 'name' => 'Rollo 25 m', 'factor' => '25', 'fractional' => false]);
                $catalog->save(ProductProvider::class, ['product_id' => $cement, 'provider_id' => $provider]);

                $inventory->adjust($cement, $shop, 'initial', '15', 'Inventario inicial demo', 'demo.cement.shop');
                $inventory->adjust($cement, $warehouse, 'initial', '80', 'Inventario inicial demo', 'demo.cement.wh');
                $bins = app(BinService::class);
                $bin = $bins->create($warehouse, ['aisle' => 'A', 'shelf' => '03', 'level' => '02', 'position' => '01']);
                $bins->move($cement, $warehouse, null, $bin, '10', 'demo.bin');
                $inventory->adjust($hose, $shop, 'initial', '24.50', 'Inventario inicial demo', 'demo.hose.shop');
                $inventory->minimum($cement, $shop, '12');

                $purchase = $purchases->draft($provider, [['product_id' => $cement, 'quantity' => 40, 'unit_cost' => '120.00']]);
                $purchases->approve($purchase);
                $line = PurchaseLine::where('purchase_id', $purchase)->firstOrFail();
                $purchases->receive($purchase, $warehouse, [$line->id => 12], 'demo.receipt');

                $transfer = $transfers->request($warehouse, $shop, [$cement => 5], 'demo.transfer');
                $transfers->prepare($transfer, 'demo.prepare');
                $transfers->ship($transfer, 'demo.ship');

                $sale = $actors->as($cashier, 'console', function () use ($quotes, $sales, $customer, $cement, $shop, $warehouse) {
                    $quotes->draft($customer, now()->addDays(15)->toDateString(), [['product_id' => $cement, 'quantity' => 20]]);
                    $id = $sales->draft($customer, [['product_id' => $cement, 'quantity' => 10]]);
                    $line = SaleLine::where('sale_id', $id)->firstOrFail();
                    $sales->confirm($id, [$line->id => [$shop => 4, $warehouse => 6]],
                        [['method' => 'cash', 'applied' => '1800', 'received' => '2000']], 'demo.sale');

                    return $id;
                });

                $ticket = Dispatch::where(['sale_id' => $sale, 'location_id' => $warehouse])->firstOrFail();
                $delivery = $actors->as($warehouseUser, 'console', function () use ($dispatches, $ticket) {
                    $dispatches->start($ticket->id);
                    $dispatches->ready($ticket->id);

                    return $dispatches->deliver($ticket->id, [$ticket->dispatchLines()->firstOrFail()->id => 3], 'demo.delivery');
                });
                $item = DeliveryLine::where('delivery_id', $delivery)->firstOrFail();
                $returns->record($delivery, $warehouse, [['delivery_line_id' => $item->id, 'quantity' => 1, 'condition' => 'damaged']],
                    'Bolsa rota en devolución demo', 'demo.return');
            });
        });
    }
}
