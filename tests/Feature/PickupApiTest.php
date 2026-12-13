<?php

namespace Tests\Feature;

use App\Events\PickupChanged;
use App\FerreStock\Catalog;
use App\FerreStock\DispatchService;
use App\FerreStock\Inventory;
use App\FerreStock\RuleViolation;
use App\FerreStock\SaleService;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\Product;
use App\Models\SaleLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PickupApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $location;

    private int $product;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
        $c = app(Catalog::class);
        $this->location = $c->save(Location::class, ['code' => 'B', 'name' => 'Bodega', 'kind' => 'warehouse']);
        $this->customer = $c->save(Customer::class, ['code' => 'C', 'name' => 'Privado', 'kind' => 'counter']);
        $unit = $c->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
        $this->product = $c->save(Product::class, ['sku' => 'A', 'name' => 'Material', 'unit_id' => $unit, 'price' => 10]);
        app(Inventory::class)->adjust($this->product, $this->location, 'initial', 10, 'Inicial', 'start');
    }

    private function order(string $key): Dispatch
    {
        $sales = app(SaleService::class);
        $id = $sales->draft($this->customer, [['product_id' => $this->product, 'quantity' => 2]]);
        $line = SaleLine::where('sale_id', $id)->sole();
        $sales->confirm($id, [$line->id => [$this->location => 2]], [['method' => 'cash', 'applied' => '20.00']], $key);

        return Dispatch::where('sale_id', $id)->sole();
    }

    private function prepare(Dispatch $dispatch): void
    {
        app(DispatchService::class)->start($dispatch->id);
        app(DispatchService::class)->ready($dispatch->id);
    }

    public function test_bin_api_requires_access_and_validates_the_destination(): void
    {
        $root = "/api/ubicaciones/$this->location";
        $position = $this->postJson("$root/posiciones", ['aisle' => 'A', 'shelf' => '03', 'level' => '02', 'position' => '01'])->assertCreated()->json('id');
        $url = "$root/productos/$this->product";
        $this->postJson("$url/mover", ['to' => $position, 'quantity' => '1.5', 'key' => 'frac'])->assertUnprocessable();
        $this->postJson("$url/mover", ['to' => $position, 'quantity' => 3, 'key' => 'place'])->assertNoContent();
        $this->getJson("$url/posiciones")->assertExactJson(['data' => [['id' => $position, 'code' => 'A-03-02-01', 'quantity' => '3.0000']]]);
        Sanctum::actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]));
        $this->getJson("$url/posiciones")->assertForbidden();
        $this->postJson("$url/mover", ['from' => $position, 'quantity' => 1, 'key' => 'remove'])->assertForbidden();
    }

    public function test_rollback_discards_queue_events(): void
    {
        $events = [];
        Event::listen(PickupChanged::class, function ($event) use (&$events) {
            $events[] = $event->status;
        });
        DB::beginTransaction();
        try {
            $this->order('rollback');
            $this->assertSame([], $events);
        } finally {
            DB::rollBack();
        }
        $this->order('success');
        $this->assertSame(['pending'], $events);
    }

    public function test_public_queue_exposes_only_active_turns_and_resets_daily(): void
    {
        $first = $this->order('first');
        $second = $this->order('second');
        $this->assertSame([1, 2], [$first->queue_number, $second->queue_number]);
        $this->prepare($first);
        app(SaleService::class)->void($second->sale_id, 'Cliente canceló', 'cancel');
        $this->assertNotNull($second->fresh()->closed_at);
        $this->assertSame('cancelled', $second->fresh()->status);
        $this->getJson("/api/turnos/$this->location")->assertExactJson(['data' => [['number' => 1, 'status' => 'ready', 'location' => 'Bodega']]]);
        $time = $first->created_at->timezone('America/Tegucigalpa')->format('H:i');
        $this->get("/pantalla/$this->location")->assertOk()->assertSee($first->reference)
            ->assertSee($time)->assertDontSee($second->reference)->assertDontSee($first->public_id);
        $this->getJson("/pantalla/$this->location")->assertExactJson(['data' => [[
            'number' => 1, 'status' => 'ready', 'location' => 'Bodega',
            'reference' => $first->reference, 'time' => $time,
        ]]]);
        $this->travel(1)->day();
        $this->assertSame(1, $this->order('third')->queue_number);
        $this->expectException(RuleViolation::class);
        app(DispatchService::class)->ready($first->id);
    }

    public function test_qr_confirmation_is_explicit_and_single_use_even_for_partial_delivery(): void
    {
        $d = $this->order('qr');
        $url = "/api/despachos/$d->id/qr";
        $scan = '/api/despachos/qr/validar';
        $confirm = '/api/despachos/qr/confirmar';
        $token = $this->postJson($url)->assertCreated()->json('token');
        $this->assertSame(hash('sha256', $token), $d->fresh()->qr_token_hash);
        $this->postJson($scan, compact('token'))->assertUnprocessable();
        $this->prepare($d);
        $this->postJson($scan, ['token' => str_repeat('a', 64)])->assertUnprocessable();
        $line = $this->postJson($scan, compact('token'))->assertOk()->assertJsonPath('lines.0.pending', '2.0000')->json('lines.0.id');
        $this->assertSame(0, $d->deliveries()->count());
        $payload = ['token' => $token, 'quantities' => [$line => 1], 'key' => 'one'];
        $this->postJson($confirm, $payload)->assertCreated();
        $this->assertSame('partial', $d->fresh()->status);
        $this->postJson($confirm, ['key' => 'retry'] + $payload)->assertUnprocessable();
        $payload['token'] = $this->postJson($url)->assertCreated()->json('token');
        $this->postJson($confirm, $payload)->assertCreated();
        $this->postJson($confirm, $payload)->assertUnprocessable();
        $this->assertSame('delivered', $d->fresh()->status);
        $this->assertSame(2, $d->deliveries()->count());
        $stock = app(Inventory::class)->balance($this->product, $this->location);
        $this->assertSame(['8.0000', '0.0000'], [$stock->physical, $stock->reserved]);
    }

    public function test_expiry_regeneration_revocation_and_operator_scope(): void
    {
        $d = $this->order('roles');
        $this->prepare($d);
        $url = "/api/despachos/$d->id/qr";
        $scan = '/api/despachos/qr/validar';
        $issue = fn () => $this->postJson($url)->assertCreated()->json('token');
        $token = $issue();
        $this->travel(25)->hours();
        $this->postJson($scan, compact('token'))->assertUnprocessable();
        $token = $issue();
        $this->deleteJson($url)->assertNoContent();
        $this->postJson($scan, compact('token'))->assertUnprocessable();
        $token = $issue();
        $current = $issue();
        $this->postJson($scan, compact('token'))->assertUnprocessable();
        $c = app(Catalog::class);
        $other = $c->save(Location::class, ['code' => 'ALT', 'kind' => 'warehouse', 'name' => 'Otra']);
        $worker = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $c->assignLocation($other, $worker->id);
        foreach ([$worker, User::factory()->create(['role' => 'cashier', 'active' => true])] as $user) {
            Sanctum::actingAs($user);
            $this->postJson($scan, ['token' => $current])->assertForbidden();
            $this->postJson('/api/despachos/qr/confirmar', ['token' => $current, 'quantities' => [$d->dispatchLines()->sole()->id => 1], 'key' => 'bad'])->assertForbidden();
        }
        Sanctum::actingAs($this->admin);
        $c->assignLocation($this->location, $worker->id);
        Sanctum::actingAs($worker);
        $this->postJson($scan, ['token' => $current])->assertOk();
    }
}
