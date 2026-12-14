<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\DispatchService;
use App\FerreStock\Inventory;
use App\FerreStock\ReturnService;
use App\FerreStock\SaleService;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Movement;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class ReportsHttpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $warehouseWorker;

    private int $store;

    private int $warehouse;

    private int $nail;

    private int $screw;

    private int $customer;

    private int $oldSale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->cashier = $this->user('cashier');
        $this->warehouseWorker = $this->user('warehouse');

        $this->asAdmin(function (): void {
            $catalog = app(Catalog::class);
            $unit = $catalog->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
            $this->nail = $catalog->save(Product::class, ['sku' => 'CLAVO', 'name' => 'Clavo', 'price' => '10', 'unit_id' => $unit]);
            $this->screw = $catalog->save(Product::class, ['sku' => 'TORN', 'name' => 'Tornillo', 'price' => '30', 'unit_id' => $unit]);
            $this->store = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store']);
            $this->warehouse = $catalog->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse']);
            $this->customer = $catalog->save(Customer::class, ['code' => 'MOST', 'name' => 'Cliente', 'kind' => 'counter']);
            $catalog->save(LocationUser::class, ['location_id' => $this->warehouse, 'user_id' => $this->warehouseWorker->id]);
            app(Inventory::class)->adjust($this->nail, $this->store, 'initial', 40, 'Inicial', 'i1');
            app(Inventory::class)->adjust($this->screw, $this->warehouse, 'initial', 40, 'Inicial', 'i2');
        });
        $this->movements();
    }

    public function test_sales_report_separates_gross_refunds_and_net_and_matches_sales_and_payments(): void
    {
        $report = $this->actingAsSanctum($this->cashier)->getJson('/api/reportes/ventas')->assertOk()->json('data');

        $this->assertSame(2, $report['count']);
        $this->assertSame('150.00', $report['gross']);
        $this->assertSame('25.00', $report['refunds_returns']);
        $this->assertSame('20.00', $report['refunds_cancellations']);
        $this->assertSame('45.00', $report['refunds']);
        $this->assertSame('105.00', $report['net']);
        $this->assertSame([1, '30.00'], [$report['voided_count'], $report['voided_amount']]);
        $this->assertSame([['method' => 'card', 'applied' => '40.00', 'refunds' => '0.00', 'net' => '40.00'], ['method' => 'cash', 'applied' => '110.00', 'refunds' => '45.00', 'net' => '65.00']], $report['by_method']);
        $this->assertCount(1, $report['by_day']);
        $this->assertSame(['count' => 2, 'gross' => '150.00', 'refunds' => '45.00', 'net' => '105.00'], collect($report['by_day'][0])->only(['count', 'gross', 'refunds', 'net'])->all());

        $included = Sale::where('status', 'confirmed')->whereKeyNot($this->oldSale)->get();
        $this->assertSame($report['gross'], $included->reduce(fn ($sum, $sale) => bcadd($sum, (string) $sale->total, 2), '0.00'));
        $this->assertSame($report['gross'], Payment::whereIn('sale_id', $included->pluck('id'))->get()->reduce(fn ($sum, $payment) => bcadd($sum, (string) $payment->applied, 2), '0.00'));
        $this->assertSame($report['refunds'], Refund::whereHas('payment', fn ($payment) => $payment->whereIn('sale_id', $included->pluck('id')))->get()->reduce(fn ($sum, $refund) => bcadd($sum, (string) $refund->amount, 2), '0.00'));
        $this->assertSame($report['refunds_returns'], Refund::whereNotNull('sales_return_id')->get()->reduce(fn ($sum, $refund) => bcadd($sum, (string) $refund->amount, 2), '0.00'));
    }

    public function test_date_range_is_inclusive_in_tegucigalpa_time_and_filters_on_the_server(): void
    {
        $this->actingAsSanctum($this->admin);
        $wide = $this->getJson('/api/reportes/ventas?from='.now()->subDays(70)->toDateString().'&to='.now()->addDay()->toDateString())->assertOk()->json('data');
        $this->assertSame([3, '160.00'], [$wide['count'], $wide['gross']]);

        DB::table('sales')->where('id', $this->oldSale)->update(['confirmed_at' => '2026-01-02 03:00:00']);
        $day = $this->getJson('/api/reportes/ventas?from=2026-01-01&to=2026-01-01')->assertOk()->json('data');
        $this->assertSame([1, '10.00', '2026-01-01'], [$day['count'], $day['gross'], $day['by_day'][0]['date']]);
        $this->assertSame(0, $this->getJson('/api/reportes/ventas?from=2026-01-02&to=2026-01-02')->json('data.count'));
        $this->assertSame(0, $this->getJson('/api/reportes/ventas?from=2025-12-31&to=2025-12-31')->json('data.count'));
    }

    public function test_top_products_net_out_cancellations_and_returns_and_order_on_the_server(): void
    {
        $this->actingAsSanctum($this->admin);
        $units = $this->getJson('/api/reportes/productos-mas-vendidos')->assertOk()->json();
        $this->assertSame(['CLAVO', 'TORN'], collect($units['data'])->pluck('sku')->all());
        $this->assertSame(
            ['rank' => 1, 'sold' => '9.0000', 'cancelled' => '2.0000', 'returned' => '3.0000', 'net_units' => '4.0000', 'gross' => '90.00', 'credited' => '50.00', 'net_amount' => '40.00'],
            collect($units['data'][0])->only(['rank', 'sold', 'cancelled', 'returned', 'net_units', 'gross', 'credited', 'net_amount'])->all(),
        );
        $this->assertSame(['2.0000', '60.00', '0.00', '60.00'], collect($units['data'][1])->only(['sold', 'gross', 'credited', 'net_amount'])->values()->all());

        $amount = $this->getJson('/api/reportes/productos-mas-vendidos?order=amount')->assertOk()->json('data');
        $this->assertSame(['TORN', 'CLAVO'], collect($amount)->pluck('sku')->all());
        $this->assertSame(['CLAVO'], collect($this->getJson('/api/reportes/productos-mas-vendidos?q=clav')->json('data'))->pluck('sku')->all());
        $this->assertCount(1, $this->getJson('/api/reportes/productos-mas-vendidos?limit=5&q=torn')->json('data'));
        $wide = $this->getJson('/api/reportes/productos-mas-vendidos?order=units&from='.now()->subDays(70)->toDateString())->json('data');
        $this->assertSame('10.0000', collect($wide)->firstWhere('sku', 'CLAVO')['sold'] ?? null);
    }

    public function test_stock_report_totals_match_movements_and_filters(): void
    {
        $this->asAdmin(fn () => app(Inventory::class)->minimum($this->nail, $this->store, 40));

        $this->actingAsSanctum($this->admin);
        $totals = collect($this->getJson('/api/reportes/existencias')->assertOk()->json('data'))->keyBy('name');
        $this->assertSame(['35.0000', '0.0000', '2.0000', '33.0000', 1, 1], [$totals['Tienda']['physical'], $totals['Tienda']['reserved'], $totals['Tienda']['damaged'], $totals['Tienda']['available'], $totals['Tienda']['products'], $totals['Tienda']['below_minimum']]);
        $this->assertSame(['40.0000', '2.0000', '0.0000', '38.0000', 1, 0], [$totals['Bodega']['physical'], $totals['Bodega']['reserved'], $totals['Bodega']['damaged'], $totals['Bodega']['available'], $totals['Bodega']['products'], $totals['Bodega']['below_minimum']]);

        foreach ([$this->store => 'Tienda', $this->warehouse => 'Bodega'] as $location => $name) {
            foreach (['physical' => 'physical_delta', 'reserved' => 'reserved_delta', 'damaged' => 'damaged_delta'] as $field => $delta) {
                $this->assertSame($totals[$name][$field], bcadd(Movement::where('location_id', $location)->get()->reduce(fn ($sum, $movement) => bcadd($sum, (string) $movement->$delta, 4), '0'), '0', 4), "$name $field");
            }
        }

        $below = collect($this->getJson('/api/reportes/existencias?below_minimum=1')->json('data'))->keyBy('name');
        $this->assertSame([1, 0], [$below['Tienda']['products'], $below['Bodega']['products']]);
        $this->assertSame(1, $this->getJson('/api/reportes/existencias?below_minimum=1')->json('stock.total'));
        $this->assertSame(['Bodega'], collect($this->getJson("/api/reportes/existencias?location_id=$this->warehouse")->json('data'))->pluck('name')->all());
        $this->assertSame([1, 0], [$this->getJson('/api/reportes/existencias?q=torn')->json('data.0.products'), $this->getJson('/api/reportes/existencias?q=torn')->json('data.1.products')]);
    }

    public function test_permissions_by_role_and_location(): void
    {
        $this->getJson('/api/reportes/ventas')->assertUnauthorized();

        $this->actingAsSanctum($this->warehouseWorker);
        $this->getJson('/api/reportes/ventas')->assertForbidden();
        $this->getJson('/api/reportes/productos-mas-vendidos')->assertForbidden();
        $this->assertSame(['Bodega'], collect($this->getJson('/api/reportes/existencias')->assertOk()->json('data'))->pluck('name')->all());
        $this->assertSame(['TORN'], collect($this->getJson('/api/reportes/existencias')->json('stock.data'))->pluck('product.sku')->all());
        $this->getJson("/api/reportes/existencias?location_id=$this->store")->assertForbidden();

        $this->actingAsSanctum($this->cashier);
        $this->getJson('/api/reportes/ventas')->assertOk();
        $this->getJson('/api/reportes/productos-mas-vendidos')->assertOk();
        $this->assertCount(2, $this->getJson('/api/reportes/existencias')->assertOk()->json('data'));
    }

    public function test_stock_export_respects_the_location_filter_and_is_closed_to_staff(): void
    {
        $csv = $this->actingAs($this->admin)->get("/reportes/existencias?export=csv&location_id=$this->warehouse")
            ->assertOk()->assertDownload('ferrestock-existencias.csv')->streamedContent();
        $this->assertStringContainsString('Bodega', $csv);
        $this->assertStringNotContainsString('Tienda', $csv);

        foreach ([$this->warehouseWorker, $this->cashier] as $worker) {
            $this->actingAs($worker)->get('/reportes/existencias?export=csv')->assertForbidden();
        }
    }

    public function test_excel_export_is_a_workbook_with_numbers_and_literal_text(): void
    {
        DB::table('products')->where('id', $this->screw)->update(['name' => '=1+1 & <clavo>']);
        $response = $this->actingAs($this->admin)->get("/reportes/existencias?export=xlsx&location_id=$this->warehouse")
            ->assertOk()->assertDownload('ferrestock-existencias.xlsx');

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
        $cells = $sheet->sheetData->row[1]->c;

        $this->assertSame('=1+1 & <clavo>', (string) $cells[1]->is->t);
        $this->assertCount(0, $cells[1]->f);
        $this->assertSame('', (string) $cells[3]['t']);
        $this->assertSame('40.0000', (string) $cells[3]->v);
        $this->assertStringNotContainsString('Tienda', $sheet->asXML());
        $zip->close();
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_server_validation_rejects_bad_filters(): void
    {
        $this->actingAsSanctum($this->admin);
        $this->getJson('/api/reportes/ventas?from=2026-02-01&to=2026-01-01')->assertJsonValidationErrors('to');
        $this->getJson('/api/reportes/ventas?from=2024-01-01&to=2026-01-01')->assertJsonValidationErrors('to');
        $this->getJson('/api/reportes/ventas?from=01/02/2026')->assertJsonValidationErrors('from');
        $this->getJson('/api/reportes/productos-mas-vendidos?order=price')->assertJsonValidationErrors('order');
        $this->getJson('/api/reportes/productos-mas-vendidos?limit=7')->assertJsonValidationErrors('limit');
        $this->getJson('/api/reportes/existencias?location_id=0')->assertJsonValidationErrors('location_id');
        $this->getJson('/api/reportes')->assertNotFound();
    }

    public function test_web_pages_state_the_rules_and_follow_each_role(): void
    {
        $this->actingAs($this->admin)->get('/reportes')->assertRedirect('/reportes/ventas');
        $this->actingAs($this->admin)->get('/reportes/ventas')->assertOk()
            ->assertSee('Qué incluye este reporte y cómo se calcula')->assertSee('Neto: bruto menos reembolsos', false)->assertSee('L 150.00')->assertSee('L 105.00');
        $this->actingAs($this->admin)->get('/reportes/ventas', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertDontSee('Qué incluye');
        $this->actingAs($this->admin)->get('/reportes/productos-mas-vendidos?order=amount')->assertOk()->assertSee('Valor acreditado')->assertSee('importe neto');
        $this->actingAs($this->warehouseWorker)->get('/reportes/existencias')->assertForbidden();
        $this->actingAs($this->cashier)->get('/reportes/ventas')->assertForbidden();
    }

    /**
     * Crea los movimientos de prueba: devoluciones aptas y dañadas, una cancelación de pendientes,
     * una venta anulada y una venta fuera del rango.
     */
    private function movements(): void
    {
        $this->asAdmin(function (): void {
            $sales = app(SaleService::class);
            $dispatch = app(DispatchService::class);

            $first = $this->sale([[$this->nail, 5]], [[$this->store => 5]], 30, 20, immediate: true);
            $delivery = Delivery::whereHas('dispatch', fn ($d) => $d->where('sale_id', $first))->sole();
            $line = $delivery->deliveryLines()->sole()->id;
            app(ReturnService::class)->record($delivery->id, $this->store, [['delivery_line_id' => $line, 'quantity' => 2, 'condition' => 'damaged']], 'Defecto', 'r1');
            app(ReturnService::class)->record($delivery->id, $this->store, [['delivery_line_id' => $line, 'quantity' => 1, 'condition' => 'fit']], 'Cambio de opinión', 'r2', '5.00');

            $second = $this->sale([[$this->nail, 4], [$this->screw, 2]], [[$this->store => 4], [$this->warehouse => 2]], 80, 20);
            $storeDispatch = Dispatch::where(['sale_id' => $second, 'location_id' => $this->store])->sole();
            $dispatch->start($storeDispatch->id);
            $dispatch->ready($storeDispatch->id);
            $dispatch->deliver($storeDispatch->id, [$storeDispatch->dispatchLines()->sole()->id => 2], 'd2');
            $sales->cancelPending($second, [Reservation::where(['location_id' => $this->store, 'sale_line_id' => SaleLine::where(['sale_id' => $second, 'product_id' => $this->nail])->sole()->id])->sole()->id => 2], 'Sin entrega', 'c2');

            $third = $this->sale([[$this->screw, 1]], [[$this->warehouse => 1]], 30, 0);
            $sales->void($third, 'Cliente desistió', 'v3');

            $this->oldSale = $this->sale([[$this->nail, 1]], [[$this->store => 1]], 10, 0, immediate: true);
            DB::table('sales')->where('id', $this->oldSale)->update(['confirmed_at' => now()->subDays(60)]);
        });
    }

    /**
     * @param  list<array{0: int, 1: int}>  $items
     * @param  list<array<int, int>>  $allocations
     */
    private function sale(array $items, array $allocations, int $cash, int $card, bool $immediate = false): int
    {
        $sales = app(SaleService::class);
        $id = $sales->draft($this->customer, array_map(fn ($item) => ['product_id' => $item[0], 'quantity' => $item[1]], $items));
        $lines = SaleLine::where('sale_id', $id)->orderBy('id')->get();
        $payments = array_values(array_filter([
            ['method' => 'cash', 'applied' => $cash.'.00'], ['method' => 'card', 'applied' => $card.'.00'],
        ], fn ($payment) => bccomp($payment['applied'], '0', 2) > 0));
        $sales->confirm($id, $lines->mapWithKeys(fn ($line, $index) => [$line->id => $allocations[$index]])->all(), $payments, 'sale.'.$id, $immediate);

        return $id;
    }

    private function actingAsSanctum(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    private function asAdmin(callable $work): mixed
    {
        return app(Actor::class)->as($this->admin, 'console', $work);
    }
}
