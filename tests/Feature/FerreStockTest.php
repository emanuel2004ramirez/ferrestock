<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Ai\AssistantToolRegistry;
use App\FerreStock\BinService;
use App\FerreStock\Catalog;
use App\FerreStock\DispatchService;
use App\FerreStock\DraftLifecycle;
use App\FerreStock\Inventory;
use App\FerreStock\PurchaseService;
use App\FerreStock\Queries;
use App\FerreStock\QuoteService;
use App\FerreStock\ReturnService;
use App\FerreStock\RuleViolation;
use App\FerreStock\SaleService;
use App\FerreStock\TransferService;
use App\FerreStock\UserService;
use App\Models\Adjustment;
use App\Models\AuditLog;
use App\Models\BinAllocation;
use App\Models\Customer;
use App\Models\DeliveryLine;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Movement;
use App\Models\Payment;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\Provider;
use App\Models\PurchaseLine;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Stock;
use App\Models\StorageBin;
use App\Models\TransferLine;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\FerreStockDemoSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FerreStockTest extends TestCase
{
    use RefreshDatabase;

    private Actor $actors;

    private Catalog $catalog;

    private Inventory $stock;

    private SaleService $sales;

    private DispatchService $dispatches;

    private User $admin;

    private int $store;

    private int $warehouse;

    private int $customer;

    private int $product;

    private int $presentation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actors = app(Actor::class);
        $this->catalog = app(Catalog::class);
        $this->stock = app(Inventory::class);
        $this->sales = app(SaleService::class);
        $this->dispatches = app(DispatchService::class);
        $this->admin = $this->user('admin');
        $this->asAdmin(function () {
            $unit = $this->catalog->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
            $this->product = $this->catalog->save(Product::class, ['sku' => 'CLAVO', 'name' => 'Clavo', 'price' => '10', 'unit_id' => $unit]);
            $this->presentation = $this->catalog->save(Presentation::class, ['code' => 'CAJA', 'name' => 'Caja', 'product_id' => $this->product, 'factor' => 12, 'fractional' => false]);
            $this->store = $this->catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store']);
            $this->warehouse = $this->catalog->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse']);
            $this->customer = $this->catalog->save(Customer::class, ['code' => 'MOST', 'name' => 'Mostrador', 'kind' => 'counter']);
            $this->stock->adjust($this->product, $this->store, 'initial', 30, 'Existencia inicial', 'initial.store');
            $this->stock->adjust($this->product, $this->warehouse, 'initial', 10, 'Existencia inicial', 'initial.warehouse');
        });
    }

    public function test_pos_edits_draft_and_replays_a_split_payment_without_duplicate_reservations(): void
    {
        $this->actingAs($this->user('warehouse'))->get('/pos')->assertForbidden();
        $this->actingAs($this->user('cashier'))->get('/pos')->assertOk()->assertSee('Nueva venta');
        $this->getJson('/api/pos?q=clav')->assertJsonPath('products.0.sku', 'CLAVO');
        $input = ['customer_id' => $this->customer, 'items' => [['product_id' => $this->product, 'quantity' => 1]]];
        $this->post('/pos', $input)->assertRedirect();
        $sale = Sale::sole();
        $input['items'][0]['presentation_id'] = $this->presentation;
        $input['items'][0]['quantity'] = 2;
        $this->put("/pos/$sale->id", $input)->assertRedirect();
        $this->get("/pos?sale=$sale->id")->assertOk()->assertSee('240.00')->assertSee('30.0000');
        $line = $sale->saleLines()->sole();
        $payload = ['allocations' => [$line->id => [$this->store => 20, $this->warehouse => 4]], 'request_key' => 'retry', 'card' => '40', 'cash' => '199'];
        $this->post('/pos/caja/abrir', ['location_id' => $this->store, 'register' => '1', 'opening_cash' => '0', 'request_key' => 'open-test'])->assertSessionHasNoErrors();
        $url = "/pos/$sale->id/confirmar";
        $missing = ['allocations' => [$line->id => [$this->store => '', $this->warehouse => '']]] + $payload;
        $message = 'Asigna una cantidad a la tienda, a la bodega o a ambas.';
        $this->from("/pos?sale=$sale->id")->post($url, $missing)
            ->assertSessionHasErrors(["allocations.$line->id" => $message]);
        $this->withCookie(session()->getName(), session()->getId())->get("/pos?sale=$sale->id")
            ->assertSee($message)->assertDontSee('field is required');
        $this->post($url, $payload)->assertSessionHasErrors();
        $this->assertDatabaseCount('payments', 0);
        $payload['cash'] = '250';
        for ($i = 0; $i < 2; $i++) {
            $this->post($url, $payload)->assertRedirect()->assertSessionHas('receipt.change', '50.00');
        }
        $this->get('/pos')->assertSee('Cambio L 50.00');
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('payments', ['method' => 'cash', 'applied' => 200, 'received' => 250, 'change' => 50]);
        $this->assertBalance($this->store, '30.0000', '20.0000');
        $this->assertBalance($this->warehouse, '10.0000', '4.0000');
    }

    public function test_pos_quote_requires_available_stock_and_converts_once(): void
    {
        $this->actingAs($this->user('cashier'))->post('/pos/cotizaciones', [
            'customer_id' => $this->customer,
            'valid_until' => today()->addDay()->toDateString(),
            'items' => [['product_id' => $this->product, 'quantity' => 12]],
        ])->assertRedirect('/pos');
        $id = QuoteLine::sole()->quote_id;
        $this->get('/pos')->assertOk()->assertSee("Cotización #$id guardada.")->assertSee('Cotizaciones por aprobar');
        $this->post("/pos/cotizaciones/$id/estado", ['status' => 'accepted'])->assertRedirect("/pos?quote=$id");
        $this->get("/pos?quote=$id")->assertOk()->assertSee('Cotización aceptada.')->assertSee('Válida hasta');
        $line = QuoteLine::sole();
        $url = "/api/pos/cotizaciones/$id/convertir";
        $payload = ['request_key' => 'conversion', 'allocations' => [$line->id => [$this->warehouse => 12]], 'transfer' => '120'];
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertDatabaseCount('sales', 0);
        $payload['allocations'] = [$line->id => [$this->store => 12]];
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.change', '0.00');
        $this->postJson($url, $payload)->assertOk();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseHas('quotes', ['id' => $id, 'status' => 'converted']);
    }

    public function test_presentation_allocations_payment_and_partial_then_final_delivery(): void
    {
        $this->asAdmin(function () {
            [$id, $line] = $this->sale(2, $this->presentation, '5.50');
            $result = $this->sales->confirm($id, [$line->id => [$this->store => 20, $this->warehouse => 4]],
                [['method' => 'cash', 'received' => '200.00', 'applied' => '190.00'], ['method' => 'card', 'applied' => '44.50']], 'confirm');
            $this->assertSame('234.50', $result['total']);
            $this->assertSame('10.00', Payment::where('sale_id', $id)->oldest('id')->firstOrFail()->change);
            $this->assertSame('24.0000', $line->base_quantity);
            $this->assertBalance($this->store, '30.0000', '20.0000');
            $this->assertBalance($this->warehouse, '10.0000', '4.0000');
            $this->catalog->save(Presentation::class, ['factor' => '10'], $this->presentation);
            $this->assertSame('12.0000', $line->fresh()->factor);

            $ticket = $this->ready($id, $this->store);
            $item = $ticket->dispatchLines()->firstOrFail()->id;
            $first = $this->dispatches->deliver($ticket->id, [$item => 6], 'delivery.1');
            $this->assertSame($first, $this->dispatches->deliver($ticket->id, [$item => 6], 'delivery.1'));
            $this->assertRule(fn () => $this->dispatches->deliver($ticket->id, [$item => 7], 'delivery.1'));
            $this->assertRule(fn () => $this->dispatches->deliver($ticket->id, [$item => 15], 'delivery.over'));
            $this->assertSame('partial', $ticket->fresh()->status);
            $this->assertBalance($this->store, '24.0000', '14.0000');
            $this->dispatches->deliver($ticket->id, [$item => 14], 'delivery.2');
            $this->assertSame('delivered', $ticket->fresh()->status);
            $this->assertBalance($this->store, '10.0000', '0.0000');
            $this->assertSame(['reference' => $ticket->reference, 'status' => 'delivered', 'location' => 'Tienda', 'number' => 1], app(Queries::class)->ticket($ticket->public_id));
        });
    }

    public function test_bins_allocate_move_and_follow_physical_withdrawals(): void
    {
        $this->asAdmin(function () {
            $bins = app(BinService::class);
            $fields = StorageBin::factory()->raw();
            $a = $bins->create($this->store, $fields);
            $b = $bins->create($this->store, ['level' => '04'] + $fields);
            $foreign = $bins->create($this->warehouse, $fields);
            $this->assertRule(fn () => $bins->create($this->store, $fields));
            $qty = BinAllocation::factory()->raw()['quantity'];
            $bins->move($this->product, $this->store, null, $a, 28, 'place');
            $bins->move($this->product, $this->store, $a, $b, 8, 'move');
            $bins->move($this->product, $this->store, $a, $b, 8, 'move');
            $this->assertSame(['20.0000', '8.0000'], array_column($bins->positions($this->product, $this->store), 'quantity'));
            $other = $this->catalog->save(Product::class, ['sku' => 'OTRO', 'name' => 'Otro', 'unit_id' => Product::findOrFail($this->product)->unit_id, 'price' => 1]);
            $this->stock->adjust($other, $this->store, 'initial', 1, 'Prueba', 'other');
            $bins->move($other, $this->store, null, $a, $qty, 'place2');
            $this->assertSame(2, StorageBin::findOrFail($a)->allocations()->count());
            $this->assertRule(fn () => $bins->move($this->product, $this->store, $a, $foreign, 1, 'foreign'));
            $this->assertRule(fn () => $bins->move($this->product, $this->store, null, $b, 3, 'over'));
            $this->assertRule(fn () => $bins->move($this->product, $this->store, $b, $a, 9, 'short'));
            $this->assertBalance($this->store, '30.0000', '0.0000');
            $this->stock->adjust($this->product, $this->store, 'loss', 21, 'Pérdida', 'loss');
            $this->assertSame(['7.0000'], array_column($bins->positions($this->product, $this->store), 'quantity'));
            $this->assertBalance($this->store, '9.0000', '0.0000');
        });
    }

    public function test_fractional_sales_in_metres_and_pounds_preserve_prices(): void
    {
        $this->asAdmin(function () {
            foreach ([['M', 'Cable', '2.50', '5.00'], ['LB', 'Clavos', '1.50', '3.00']] as [$code,$name,$qty,$total]) {
                $unit = $this->catalog->save(Unit::class, ['code' => $code, 'name' => $code, 'fractional' => true]);
                $product = $this->catalog->save(Product::class, ['sku' => $code, 'name' => $name, 'price' => '2', 'unit_id' => $unit]);
                $this->stock->adjust($product, $this->store, 'initial', 4, 'Inicial', $code);
                $id = $this->sales->draft($this->customer, [['product_id' => $product, 'quantity' => $qty]]);
                $line = SaleLine::where('sale_id', $id)->sole();
                $this->sales->confirm($id, [$line->id => [$this->store => $qty]], [$this->cash($total)], 'sale'.$code, true);
                $this->catalog->save(Product::class, ['price' => '3'], $product);
                $this->assertSame([$qty.'00', $total, '2.00'], [$line->fresh()->delivered, $line->fresh()->subtotal, $line->fresh()->unit_price]);
            }
            $this->assertRule(fn () => $this->sale(0));
            $this->assertRule(fn () => $this->sale(-1));
        });
    }

    public function test_indivisible_quantity_and_decimal_fraction_conversion(): void
    {
        $this->asAdmin(function () {
            $this->assertRule(fn () => $this->sale('1.5'));
            $this->assertRule(fn () => $this->sale('0.5', $this->presentation));
            $unit = $this->catalog->save(Unit::class, ['code' => 'M', 'name' => 'Metro', 'fractional' => true]);
            $hose = $this->catalog->save(Product::class, ['sku' => 'MANG', 'name' => 'Manguera', 'unit_id' => $unit, 'price' => '1.01']);
            $this->stock->adjust($hose, $this->store, 'initial', '2.50', 'Alta de manguera', 'hose.initial');
            $id = $this->sales->draft($this->customer, [['product_id' => $hose, 'quantity' => '1.50']]);
            $sale = Sale::findOrFail($id);
            $this->assertSame('1.52', $sale->total);
            $this->assertSame('1.5000', $sale->saleLines->sole()->base_quantity);
        });
    }

    public function test_insufficient_stock_and_payment_failure_rollback_before_retry(): void
    {
        $this->asAdmin(function () {
            [$id, $line] = $this->sale(31);
            $before = Movement::count();
            $auditBefore = AuditLog::count();
            $this->assertRule(fn () => $this->sales->confirm($id, [$line->id => [$this->store => 31]], [$this->cash('310')], 'confirm'));
            $allocations = [$line->id => [$this->store => 30, $this->warehouse => 1]];
            $this->assertRule(fn () => $this->sales->confirm($id, $allocations, [$this->cash('309')], 'confirm'));
            $this->assertSame($before, Movement::count());
            $this->assertSame($auditBefore, AuditLog::count());
            $this->assertSame('draft', Sale::findOrFail($id)->status);
            $this->assertFalse(Payment::where('sale_id', $id)->exists());
            $this->assertFalse(Dispatch::where('sale_id', $id)->exists());
            $this->assertBalance($this->store, '30.0000', '0.0000');
            $result = $this->sales->confirm($id, $allocations, [$this->cash('310')], 'confirm');
            $this->assertSame($result, $this->sales->confirm($id, $allocations, [$this->cash('310')], 'confirm'));
            $this->assertRule(fn () => $this->sales->confirm($id, $allocations, [$this->cash('310')], 'other'));
            [$another, $anotherLine] = $this->sale(1);
            $this->assertRule(fn () => $this->sales->confirm($another, [$anotherLine->id => [$this->store => 1]], [$this->cash('10')], 'another'));
        });
    }

    public function test_reassignment_void_and_draft_restoration_preserve_inventory_history(): void
    {
        $this->asAdmin(function () {
            [$draft] = $this->sale(2);
            $before = Movement::count();
            $lifecycle = app(DraftLifecycle::class);
            $lifecycle->trash(Sale::class, $draft);
            $this->assertNull(Sale::find($draft));
            $lifecycle->restore(Sale::class, $draft);
            $this->assertSame($before, Movement::count());
            $this->assertSame(1, Sale::findOrFail($draft)->saleLines()->count());

            [$id, $line] = $this->sale(10);
            $this->sales->confirm($id, [$line->id => [$this->store => 10]], [$this->cash('100')], 'sale');
            $this->assertRule(fn () => $lifecycle->trash(Sale::class, $id));
            $reservation = $line->reservations()->firstOrFail();
            $new = $this->sales->reassign($reservation->id, $this->warehouse, 4, 'reassign');
            $this->assertSame($this->warehouse, Dispatch::findOrFail($new)->location_id);
            $this->assertBalance($this->store, '30.0000', '6.0000');
            $this->assertBalance($this->warehouse, '10.0000', '4.0000');
            $this->assertRule(fn () => $this->stock->adjust($this->product, $this->store, 'count', 5, 'Conteo', 'count'));
            $this->sales->void($id, 'Cliente desistió', 'void');
            $this->assertSame('voided', Sale::findOrFail($id)->status);
            $this->assertSame('10.0000', $line->fresh()->cancelled);
            $this->assertSame('100.00', Refund::whereHas('payment', fn ($q) => $q->where('sale_id', $id))->sole()->amount);
            $this->assertBalance($this->store, '30.0000', '0.0000');
            $this->assertBalance($this->warehouse, '10.0000', '0.0000');
            $this->catalog->trash(Product::class, $this->product);
            $this->assertSame($this->product, $line->fresh()->product->id);
            $this->assertRule(fn () => $this->sale(1));
        });
    }

    public function test_purchase_http_flow_scopes_receipts_and_compensates_before_cancellation(): void
    {
        $provider = $this->asAdmin(fn () => $this->catalog->save(Provider::class, ['code' => 'PR', 'name' => 'Proveedor de prueba']));
        $this->actingAs($this->admin)->get('/compras')->assertOk()->assertSee('Nueva compra')->assertDontSee('Guardar borrador');
        $this->get('/compras/crear')->assertOk()->assertSee('Guardar borrador');
        $this->actingAs($this->user('warehouse'))->get('/compras/crear')->assertForbidden();
        $this->actingAs($this->admin);
        $draft = ['provider_id' => $provider, 'items' => [['product_id' => $this->product, 'quantity' => '6', 'unit_cost' => '2.50']]];
        $id = $this->postJson('/api/compras', $draft)->assertCreated()->json('purchase_id');
        $path = '/api/compras/'.$id;
        $draft['items'][0]['quantity'] = '8';
        $this->putJson($path, $draft)->assertOk();
        $this->get('/compras/'.$id)->assertOk()->assertSee('Editar borrador');
        $this->postJson($path.'/aprobar')->assertOk();
        $line = PurchaseLine::where('purchase_id', $id)->sole();
        $worker = $this->user('warehouse');
        $this->asAdmin(fn () => $this->catalog->save(LocationUser::class, ['location_id' => $this->warehouse, 'user_id' => $worker->id]));
        $this->actingAs($worker);
        $data = ['location_id' => $this->store, 'quantities' => [$line->id => '3'], 'request_key' => 'incoming'];
        $this->postJson($path.'/recepciones', $data)->assertForbidden();
        $data['location_id'] = $this->warehouse;
        $receipt = $this->postJson($path.'/recepciones', $data)->assertOk()->json('receipt_id');
        $this->postJson($path.'/recepciones', $data)->assertOk()->assertJsonPath('receipt_id', $receipt);
        $data['quantities'][$line->id] = '6';
        $data['request_key'] = 'too-many';
        $this->postJson($path.'/recepciones', $data)->assertUnprocessable();
        $this->get('/compras/'.$id)->assertOk()->assertSee('Registrar recepción')->assertDontSee('Revertir recepción');
        $reason = ['reason' => 'Corrección', 'request_key' => 'undo'];
        $this->postJson($path.'/recepciones/'.$receipt.'/revertir', $reason)->assertForbidden();
        $this->actingAs($this->admin);
        $this->postJson($path.'/cancelar', $reason)->assertUnprocessable();
        $this->postJson($path.'/recepciones/'.$receipt.'/revertir', $reason)->assertOk();
        $this->postJson($path.'/cancelar', $reason)->assertOk();
        $this->assertBalance($this->warehouse, '10.0000', '0.0000');
        $this->getJson($path)->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.purchase_lines.0.received', '0.0000');
    }

    public function test_purchase_receives_partially_and_compensates_without_deleting_receipt(): void
    {
        $this->asAdmin(function () {
            $purchases = app(PurchaseService::class);
            $provider = $this->catalog->save(Provider::class, ['code' => 'PRO', 'name' => 'Proveedor']);
            $id = $purchases->draft($provider, [['product_id' => $this->product, 'quantity' => 20, 'unit_cost' => '7.28']]);
            $purchases->approve($id);
            $this->assertBalance($this->store, '30.0000', '0.0000');
            $line = PurchaseLine::where('purchase_id', $id)->sole();
            $receipt = $purchases->receive($id, $this->store, [$line->id => 8], 'receipt');
            $this->assertSame($receipt, $purchases->receive($id, $this->store, [$line->id => 8], 'receipt'));
            $this->assertSame('8.0000', $line->fresh()->received);
            $this->assertRule(fn () => $purchases->receive($id, $this->store, [$line->id => 13], 'over'));
            $this->assertBalance($this->store, '38.0000', '0.0000');
            $reversal = $purchases->reverse($receipt, 'Recepción registrada por error', 'reverse');
            $this->assertSame($reversal, Receipt::findOrFail($receipt)->receiptReversal->id);
            $this->assertBalance($this->store, '30.0000', '0.0000');
            $this->assertSame('0.0000', $line->fresh()->received);
            $this->assertRule(fn () => $purchases->reverse($receipt, 'Duplicada', 'again'));
            $second = $purchases->receive($id, $this->store, [$line->id => 2], 'new');
            $this->stock->adjust($this->product, $this->store, 'loss', 1, 'Pérdida posterior', 'loss');
            $this->assertRule(fn () => $purchases->reverse($second, 'Movimiento posterior', 'guard'));
        });
    }

    public function test_transfer_keeps_shipments_in_transit_and_resolves_only_quantities_received(): void
    {
        $this->asAdmin(function () {
            $transfers = app(TransferService::class);
            $id = $transfers->request($this->store, $this->warehouse, [$this->product => 8], 'request');
            $this->assertBalance($this->store, '30.0000', '0.0000');
            $transfers->prepare($id, 'prepare');
            $this->assertBalance($this->store, '30.0000', '8.0000');
            $transfers->ship($id, 'ship');
            $this->assertSame($id, $transfers->ship($id, 'ship'));
            $line = TransferLine::where('transfer_id', $id)->sole();
            $this->assertSame('8.0000', TransferService::inTransit($line));
            $this->assertBalance($this->store, '22.0000', '0.0000');
            $this->assertBalance($this->warehouse, '10.0000', '0.0000');
            $this->assertRule(fn () => $transfers->cancel($id, 'cancel'));
            $transfers->receive($id, [$line->id => 5], 'partial');
            $this->assertBalance($this->warehouse, '15.0000', '0.0000');
            $this->assertSame('3.0000', TransferService::inTransit($line->fresh()));
            $transfers->difference($id, [$line->id => 2], 'return', 'Retorno por diferencia', 'return');
            $transfers->difference($id, [$line->id => 1], 'loss', 'Pérdida comprobada', 'lost');
            $this->assertBalance($this->store, '24.0000', '0.0000');
            $this->assertSame('0.0000', TransferService::inTransit($line->fresh()));
        });
    }

    public function test_returns_and_pending_cancellation_refund_original_payment(): void
    {
        $this->asAdmin(function () {
            [$id, $line] = $this->sale(10);
            $this->sales->confirm($id, [$line->id => [$this->store => 10]], [$this->cash('100')], 'confirm');
            $dispatch = $this->ready($id, $this->store);
            $delivery = $this->dispatches->deliver($dispatch->id, [$dispatch->dispatchLines()->sole()->id => 5], 'deliver');
            $item = DeliveryLine::where('delivery_id', $delivery)->sole();
            $returns = app(ReturnService::class);
            $input = [['delivery_line_id' => $item->id, 'quantity' => 2, 'condition' => 'fit'],
                ['delivery_line_id' => $item->id, 'quantity' => 2, 'condition' => 'damaged']];
            $result = $returns->record($delivery, $this->store, $input, 'Devolución parcial', 'return');
            $this->assertSame($result, $returns->record($delivery, $this->store, $input, 'Devolución parcial', 'return'));
            $this->assertRule(fn () => $returns->record($delivery, $this->store, [$input[0]], 'Exceso', 'over'));
            $this->assertBalance($this->store, '29.0000', '5.0000', '2.0000');
            $this->assertRule(fn () => $this->sales->void($id, 'Intenta anular', 'void'));
            $this->sales->cancelPending($id, [$line->reservations()->sole()->id => 5], 'Cancela pendiente', 'cancel');
            $this->assertBalance($this->store, '29.0000', '0.0000', '2.0000');
            $this->assertSame('delivered', $dispatch->fresh()->status);
            $this->assertSame(['40.00', '50.00'], Refund::whereHas('payment', fn ($q) => $q->where('sale_id', $id))->oldest('id')->get()->pluck('amount')->all());
        });
    }

    public function test_quote_revalidates_price_without_silent_change_and_converts_once(): void
    {
        $this->asAdmin(function () {
            $quotes = app(QuoteService::class);
            $quote = $quotes->draft($this->customer, now()->addDay()->toDateString(), [['product_id' => $this->product, 'quantity' => 4]]);
            $quotes->transition($quote, 'accepted');
            $line = QuoteLine::where('quote_id', $quote)->sole();
            $allocation = [$line->id => [$this->store => 4]];
            $this->catalog->save(Product::class, ['price' => '11'], $this->product);
            $this->assertRule(fn () => $this->sales->convertQuote($quote, $allocation, [$this->cash('44')], 'quote'));
            $this->assertSame('40.00', Quote::findOrFail($quote)->total);
            $this->assertBalance($this->store, '30.0000', '0.0000');
            $this->catalog->save(Product::class, ['price' => '10'], $this->product);
            $result = $this->sales->convertQuote($quote, $allocation, [$this->cash('40')], 'quote');
            $this->assertSame($result['id'], Quote::findOrFail($quote)->sale->id);
            $this->assertSame($result, $this->sales->convertQuote($quote, $allocation, [$this->cash('40')], 'quote'));
            $this->assertRule(fn () => $this->sales->convertQuote($quote, $allocation, [$this->cash('40')], 'quote.other'));
        });
    }

    public function test_immediate_delivery_reuses_the_dispatch_flow(): void
    {
        $cashier = $this->user('cashier');
        $this->actors->as($cashier, 'web', function () {
            [$id, $line] = $this->sale(3);
            $result = $this->sales->confirm($id, [$line->id => [$this->store => 3]], [$this->cash('30')], 'immediate', immediate: true);
            $this->assertSame($result, $this->sales->confirm($id, [$line->id => [$this->store => 3]], [$this->cash('30')], 'immediate', immediate: true));
            $dispatch = Dispatch::where('sale_id', $id)->sole();
            $this->assertSame('delivered', $dispatch->status);
            $this->assertSame('3.0000', $dispatch->deliveries()->sole()->deliveryLines()->sole()->quantity);
            $this->assertBalance($this->store, '27.0000', '0.0000');
        });
    }

    public function test_assistant_clarifies_presentations_and_creates_only_a_priced_draft(): void
    {
        $this->asAdmin(function () {
            $tools = app(AssistantToolRegistry::class);
            $admin = $this->admin;
            $arguments = ['customer' => 'MOST', 'items' => [['product' => 'CLAVO', 'quantity' => 2]]];
            $this->assertArrayHasKey('clarification', $tools->execute($admin, 'prepare_quote_draft', $arguments)['data']);
            $arguments['items'][0]['presentation'] = 'CAJA';
            $proposal = $tools->execute($admin, 'prepare_quote_draft', $arguments);
            $this->assertSame('pending_user_confirmation', $proposal['data']['status']);
            $this->assertSame(0, Quote::where('customer_id', $this->customer)->count());
            $quote = Quote::findOrFail($tools->confirmQuote($admin, $proposal['ui']['actions'][0]['token'])['quote_id']);
            $this->assertSame('draft', $quote->status);
            $this->assertSame('240.00', $quote->total);
            $this->assertBalance($this->store, '30.0000', '0.0000');
        });
    }

    public function test_innodb_rejects_a_balance_that_cannot_cover_reservations(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('La restricción CHECK de este escenario se ejecuta en InnoDB.');
        }
        try {
            DB::table('stocks')->where('product_id', $this->product)->where('location_id', $this->store)->update(['reserved' => '31']);
            $this->fail('InnoDB permitió un saldo por debajo de la reserva.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('ck_stocks', $exception->getMessage());
        }
        $this->assertBalance($this->store, '30.0000', '0.0000');
    }

    public function test_location_roles_and_sanctum_protect_operations_and_assistant_tools(): void
    {
        $warehouseUser = $this->user('warehouse');
        $ticket = $this->asAdmin(function () use ($warehouseUser) {
            $this->catalog->save(LocationUser::class, ['location_id' => $this->warehouse, 'user_id' => $warehouseUser->id]);
            [$id, $line] = $this->sale(1);
            $this->sales->confirm($id, [$line->id => [$this->store => 1]], [$this->cash('10')], 'auth.sale');

            return Dispatch::where('sale_id', $id)->sole();
        });
        Sanctum::actingAs($warehouseUser);
        $this->assertSame(0, app(Queries::class)->pending()->total());
        $result = app(AssistantToolRegistry::class)->execute($warehouseUser, 'product_availability', ['product_id' => $this->product, 'quantity' => 11])['data'];
        $this->assertFalse($result['sufficient']);
        $this->assertCount(1, $result['locations']);
        try {
            $this->dispatches->start($ticket->id);
            $this->fail('Bodega consiguió preparar desde una ubicación ajena.');
        } catch (AuthorizationException) {
            $this->assertSame('pending', $ticket->fresh()->status);
        }
        $this->expectException(AuthorizationException::class);
        app(AssistantToolRegistry::class)->execute($warehouseUser, 'prepare_quote_draft', ['items' => []]);
    }

    public function test_four_audit_events_are_atomic_and_use_each_responsible_user(): void
    {
        $editor = $this->user('admin');
        $id = $this->asAdmin(fn () => $this->catalog->save(Provider::class, ['code' => 'AUD', 'name' => 'Original', 'created_by' => $editor->id]));
        $this->actors->as($editor, 'api', fn () => $this->catalog->save(Provider::class, ['name' => 'Editado'], $id));
        $this->asAdmin(fn () => $this->catalog->trash(Provider::class, $id));
        $trashed = Provider::onlyTrashed()->findOrFail($id);
        $this->assertSame($this->admin->id, $trashed->deleted_by);
        $this->assertSame($editor->id, $trashed->updated_by);
        $this->actors->as($editor, 'api', fn () => $this->catalog->restore(Provider::class, $id));
        $restored = Provider::findOrFail($id);
        $this->assertSame($this->admin->id, $restored->created_by);
        $this->assertSame($editor->id, $restored->updated_by);
        $this->assertNull($restored->deleted_by);
        $logs = AuditLog::where(['entity' => 'providers', 'entity_id' => $id])->oldest('id')->get();
        $this->assertSame(['created', 'updated', 'deleted', 'restored'], $logs->pluck('action')->all());
        $this->assertSame([$this->admin->id, $editor->id, $this->admin->id, $editor->id], $logs->pluck('actor_id')->all());
        $this->assertSame('Original', $logs[1]->before['name']);
        $this->assertSame('Editado', $logs[1]->after['name']);
        $this->assertSame('api', $logs[3]->source);
        $this->assertRule(fn () => Provider::whereKey($id)->forceDelete());
    }

    public function test_expiration_and_changed_factor_prevent_quote_conversion(): void
    {
        $this->asAdmin(function () {
            $quotes = app(QuoteService::class);
            $input = [['product_id' => $this->product, 'presentation_id' => $this->presentation, 'quantity' => 1]];
            $validUntil = today()->toDateString();
            $draft = $quotes->draft($this->customer, $validUntil, $input);
            $accepted = $quotes->draft($this->customer, $validUntil, $input);
            $quotes->transition($accepted, 'accepted');
            $line = Quote::findOrFail($accepted)->quoteLines()->sole();
            $convert = fn () => $this->sales->convertQuote($accepted, [$line->id => [$this->store => 12]], [$this->cash('120')], 'convert');

            $this->catalog->save(Presentation::class, ['factor' => 10], $this->presentation);
            $this->assertRule($convert);
            $this->catalog->save(Presentation::class, ['factor' => 12], $this->presentation);
            $this->travel(1)->day();
            $this->assertRule(fn () => $quotes->transition($draft, 'accepted'));
            $this->assertRule($convert);
            $quotes->transition($accepted, 'expired');
            $this->assertSame('expired', Quote::findOrFail($accepted)->status);
            $this->assertDatabaseCount('sales', 0);
            $this->assertBalance($this->store, '30.0000', '0.0000');
        });
    }

    public function test_reassignment_requires_new_preparation_and_cannot_deliver_a_foreign_line(): void
    {
        $this->asAdmin(function () {
            [$sale, $line] = $this->sale(6);
            $this->sales->confirm($sale, [$line->id => [$this->store => 3, $this->warehouse => 3]], [$this->cash('60')], 'assign');
            $store = $this->ready($sale, $this->store);
            $other = $line->reservations()->where('location_id', $this->warehouse)->sole();
            $this->assertRule(fn () => $this->dispatches->deliver($store->id, [$other->dispatchLine->id => 1], 'wrong'));
            $this->assertSame($store->id, $this->sales->reassign($other->id, $this->store, 2, 'move'));
            $this->assertSame('preparing', $store->fresh()->status);
            $this->assertNull($store->fresh()->ready_at);
            $this->assertDatabaseCount('deliveries', 0);
            $this->assertDatabaseCount('dispatches', 2);
            $this->assertBalance($this->store, '30.0000', '5.0000');
            $this->assertBalance($this->warehouse, '10.0000', '1.0000');
        });
    }

    public function test_partial_refund_never_exceeds_the_line_or_original_payment(): void
    {
        $this->asAdmin(function () {
            [$sale, $line] = $this->sale(3, discount: '0.01');
            $payments = [$this->cash('8.00'), ['method' => 'card', 'applied' => '21.99']];
            $this->sales->confirm($sale, [$line->id => [$this->store => 3]], $payments, 'charge', immediate: true);
            $item = DeliveryLine::sole();
            $input = [['delivery_line_id' => $item->id, 'quantity' => 1, 'condition' => 'fit']];
            $return = fn (string $key, ?string $amount = null) => app(ReturnService::class)->record(
                $item->delivery_id, $this->store, $input, 'Devolución', $key, $amount
            );
            $this->assertRule(fn () => $return('first', '10.01'));
            $this->assertDatabaseCount('refunds', 0);
            $this->assertBalance($this->store, '27.0000', '0.0000');
            $return('first');
            $return('second');
            $return('third', '5.00');
            $this->assertSame(['8.00', '2.00', '9.99', '5.00'], Refund::oldest('id')->get()->pluck('amount')->all());
            $this->assertRule(fn () => $return('over'));
            $this->assertBalance($this->store, '30.0000', '0.0000');
        });
    }

    public function test_stock_and_audit_cannot_be_edited_outside_their_services(): void
    {
        $stock = Stock::where('location_id', $this->store)->sole();
        $this->assertRule(fn () => $stock->increment('physical'));
        $this->assertRule(fn () => Stock::query()->incrementEach(['physical' => 2]));
        $this->assertRule(fn () => Stock::query()->decrement('physical'));
        $this->assertRule(fn () => Stock::query()->update(['physical' => 0]));
        $this->assertRule(fn () => Movement::query()->delete());
        $this->assertRule(fn () => AuditLog::query()->touch());
        $this->assertRule(fn () => $stock->forceDelete());
        $this->assertBalance($this->store, '30.0000', '0.0000');
    }

    public function test_inventory_http_adjustments_are_idempotent_and_location_scoped(): void
    {
        $this->actingAs($this->admin)->get('/inventario')->assertOk()->assertSee('Clavo');
        $this->get('/inventario/movimientos')->assertOk()->assertSee('Entrada inicial');
        $pair = ['product_id' => $this->product, 'location_id' => $this->store];
        $this->putJson('/api/inventario/minimo', $pair + ['quantity' => 8])->assertOk();
        $payload = $pair + ['kind' => 'damage', 'reason' => 'Material quebrado', 'quantity' => 3];
        $headers = ['Idempotency-Key' => 'damaged-box'];
        $id = $this->postJson('/api/inventario/ajustes', $payload, $headers)->assertOk()->json('adjustment_id');
        $this->postJson('/api/inventario/ajustes', $payload, $headers)->assertOk()->assertJsonPath('adjustment_id', $id);
        $this->postJson('/api/inventario/ajustes', ['quantity' => 2] + $payload, $headers)->assertUnprocessable();
        $this->assertBalance($this->store, '30.0000', '0.0000', '3.0000');
        $this->getJson('/api/inventario?'.http_build_query($pair))->assertOk()
            ->assertJsonPath('data.0.available', '27.0000')->assertJsonPath('data.0.minimum', '8.0000');
        $worker = $this->user('warehouse');
        $this->asAdmin(fn () => $this->catalog->save(LocationUser::class, ['location_id' => $this->warehouse, 'user_id' => $worker->id]));
        Sanctum::actingAs($worker);
        foreach (['/api/inventario', '/api/inventario/movimientos'] as $path) {
            $this->getJson($path)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.location_id', $this->warehouse);
            $this->getJson($path.'?location_id='.$this->store)->assertForbidden();
        }
        $this->postJson('/api/inventario/ajustes', $payload, $headers)->assertForbidden();
    }

    public function test_damage_repair_count_and_transfer_cancellation_preserve_reservations(): void
    {
        $this->asAdmin(function () {
            $adjust = fn (string $kind, int $quantity) => $this->stock->adjust($this->product, $this->store, $kind, $quantity, 'Prueba', $kind);
            $damage = $adjust('damage', 4);
            $origin = Adjustment::findOrFail($damage);
            $this->assertTrue($origin->movements()->sole()->origin->is($origin));
            $transfers = app(TransferService::class);
            $transfer = $transfers->request($this->store, $this->warehouse, [$this->product => 20], 'transfer');
            $transfers->prepare($transfer, 'prepare');
            $this->assertRule(fn () => $adjust('loss', 7));
            $this->assertRule(fn () => $adjust('count', 23));
            $this->assertRule(fn () => $adjust('repair', 5));
            $this->assertBalance($this->store, '30.0000', '20.0000', '4.0000');
            $adjust('repair', 2);
            $adjust('count', 22);
            $transfers->cancel($transfer, 'cancel');
            $this->assertBalance($this->store, '22.0000', '0.0000', '2.0000');
        });
    }

    public function test_soft_deleted_codes_stay_unique_and_associations_are_restorable(): void
    {
        $this->asAdmin(function () {
            $worker = $this->user('warehouse');
            $id = $this->catalog->save(LocationUser::class, ['user_id' => $worker->id, 'location_id' => $this->warehouse]);
            $this->assertSame($this->warehouse, $worker->locations()->sole()->id);
            $this->catalog->trash(LocationUser::class, $id);
            $this->assertCount(0, $worker->locations()->get());
            $this->catalog->restore(LocationUser::class, $id);
            $this->assertSame($worker->id, Location::findOrFail($this->warehouse)->users()->sole()->id);
            $product = Product::findOrFail($this->product);
            $this->assertRule(fn () => $this->catalog->save(Product::class, ['sku' => 'OTRO'], $product->id));
            $this->catalog->trash(Product::class, $product->id);
            $this->assertRule(fn () => $this->catalog->save(Product::class, $product->toArray()));
            $this->catalog->restore(Product::class, $product->id);
            $this->assertDatabaseCount('movements', 2);
        });
    }

    public function test_access_revocation_is_audited_and_blocks_business_operations(): void
    {
        $cashier = $this->user('cashier');
        $cashier->createToken('caja');
        $this->asAdmin(fn () => app(UserService::class)->access($cashier->id, 'cashier', false));
        $this->assertCount(0, $cashier->tokens);
        $log = AuditLog::where('entity', 'users')->where('entity_id', $cashier->id)->sole();
        $this->assertTrue($log->actor->is($this->admin));
        $this->assertArrayNotHasKey('password', $log->before);
        $this->assertArrayNotHasKey('remember_token', $log->after);
        $this->expectException(AuthorizationException::class);
        $this->actors->as($cashier, 'web', fn () => $this->sale(1));
    }

    public function test_demo_is_repeatable_and_every_balance_matches_its_movements(): void
    {
        $this->seed(FerreStockDemoSeeder::class);
        $count = Movement::count();
        $this->seed(FerreStockDemoSeeder::class);
        $this->assertSame($count, Movement::count());
        $this->assertDatabaseHas('dispatches', ['status' => 'partial']);
        $this->assertDatabaseHas('transfers', ['status' => 'dispatched']);
        $this->assertDatabaseHas('sales_return_lines', ['condition' => 'damaged']);
        $this->assertDatabaseHas('purchase_lines', ['received' => 12, 'base_quantity' => 40]);
        $this->assertDatabaseHas('quotes', ['status' => 'draft']);
        foreach (Stock::all() as $stock) {
            $entries = Movement::where('product_id', $stock->product_id)->where('location_id', $stock->location_id)->get();
            foreach (['physical', 'reserved', 'damaged'] as $field) {
                $sum = $entries->reduce(fn (string $sum, Movement $entry) => bcadd($sum, $entry->{$field.'_delta'}, 4), '0.0000');
                $this->assertSame($stock->$field, $sum);
            }
            foreach ($entries as $entry) {
                $this->assertNotNull($entry->origin);
            }
        }
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    private function asAdmin(callable $work): mixed
    {
        return $this->actors->as($this->admin, 'console', $work);
    }

    private function sale(int|string $quantity, ?int $presentation = null, string $discount = '0'): array
    {
        $id = $this->sales->draft($this->customer, [['product_id' => $this->product, 'quantity' => $quantity, 'presentation_id' => $presentation, 'discount' => $discount]]);

        return [$id, SaleLine::where('sale_id', $id)->sole()];
    }

    private function cash(string $amount): array
    {
        return ['method' => 'cash', 'applied' => $amount];
    }

    private function ready(int $sale, int $location): Dispatch
    {
        $dispatch = Dispatch::where(['sale_id' => $sale, 'location_id' => $location])->sole();
        $this->dispatches->start($dispatch->id);
        $this->dispatches->ready($dispatch->id);

        return $dispatch;
    }

    private function assertBalance(int $location, string $physical, string $reserved, string $damaged = '0.0000'): void
    {
        $stock = $this->stock->balance($this->product, $location);
        $this->assertSame([$physical, $reserved, $damaged], [$stock->physical, $stock->reserved, $stock->damaged]);
        $deltas = Movement::where(['location_id' => $location, 'product_id' => $this->product])->get();
        foreach (['physical', 'reserved', 'damaged'] as $field) {
            $sum = $deltas->reduce(fn ($sum, $movement) => bcadd($sum, $movement->{$field.'_delta'}, 4), '0.0000');
            $this->assertSame($stock->$field, $sum);
        }
    }

    private function assertRule(callable $work): void
    {
        try {
            $work();
        } catch (RuleViolation $exception) {
            $this->assertNotSame('', $exception->getMessage());

            return;
        }
        $this->fail('La operación debía rechazarse.');
    }
}
