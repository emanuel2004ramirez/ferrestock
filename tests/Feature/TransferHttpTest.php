<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\Inventory;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Product;
use App\Models\Transfer;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransferHttpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $originOperator;

    private User $destinationOperator;

    private User $outsider;

    private int $origin;

    private int $destination;

    private int $other;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->cashier = $this->user('cashier');
        $this->originOperator = $this->user('warehouse');
        $this->destinationOperator = $this->user('warehouse');
        $this->outsider = $this->user('warehouse');

        $this->asAdmin(function (): void {
            $catalog = app(Catalog::class);
            $unit = $catalog->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
            $this->product = $catalog->save(Product::class, ['sku' => 'CLAVO', 'name' => 'Clavo', 'price' => '10', 'unit_id' => $unit]);
            $this->origin = $catalog->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse']);
            $this->destination = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store']);
            $this->other = $catalog->save(Location::class, ['code' => 'BO2', 'name' => 'Bodega norte', 'kind' => 'warehouse']);
            $catalog->save(LocationUser::class, ['location_id' => $this->origin, 'user_id' => $this->originOperator->id]);
            $catalog->save(LocationUser::class, ['location_id' => $this->destination, 'user_id' => $this->destinationOperator->id]);
            $catalog->save(LocationUser::class, ['location_id' => $this->other, 'user_id' => $this->outsider->id]);
            app(Inventory::class)->adjust($this->product, $this->origin, 'initial', 30, 'Inicial', 'initial.origin');
        });
    }

    public function test_only_admin_requests_and_validation_rejects_bad_payloads(): void
    {
        $payload = fn (array $override = []) => $override + [
            'origin_id' => $this->origin, 'destination_id' => $this->destination,
            'items' => [['product_id' => $this->product, 'quantity' => '8']],
        ];

        foreach ([$this->cashier, $this->originOperator, $this->destinationOperator] as $user) {
            $this->actingAsSanctum($user)->postJson('/api/traslados', $payload(), ['Idempotency-Key' => 'x'.$user->id])->assertForbidden();
        }

        $this->actingAsSanctum($this->admin);
        $this->postJson('/api/traslados', $payload())->assertUnprocessable()->assertJsonValidationErrors('request_key');
        $this->postJson('/api/traslados', $payload(['destination_id' => $this->origin]), ['Idempotency-Key' => 'same'])->assertJsonValidationErrors('destination_id');
        $this->postJson('/api/traslados', $payload(['items' => [['product_id' => $this->product, 'quantity' => '1'], ['product_id' => $this->product, 'quantity' => '2']]]), ['Idempotency-Key' => 'dup'])
            ->assertJsonValidationErrors('items.1.product_id');
        $this->postJson('/api/traslados', $payload(['items' => [['product_id' => $this->product, 'quantity' => 'abc']]]), ['Idempotency-Key' => 'nan'])->assertJsonValidationErrors('items.0.quantity');
        $this->postJson('/api/traslados', $payload(['items' => [['product_id' => $this->product, 'quantity' => '0']]]), ['Idempotency-Key' => 'zero'])->assertUnprocessable();

        $this->postJson('/api/traslados', $payload(), ['Idempotency-Key' => 'ok'])->assertCreated()->assertJsonStructure(['transfer_id']);
        $this->assertSame(1, Transfer::count());
    }

    public function test_physical_leaves_origin_on_ship_and_destination_receives_only_what_arrived(): void
    {
        $id = $this->requested(8);
        $line = Transfer::findOrFail($id)->transferLines()->sole()->id;

        $this->actingAsSanctum($this->originOperator);
        $this->postJson("/api/traslados/$id/preparar", [], ['Idempotency-Key' => 'prep'])->assertOk()->assertJson(['status' => 'preparing']);
        $this->assertSame(['30.0000', '8.0000'], $this->balance($this->origin));

        $this->postJson("/api/traslados/$id/despachar", [], ['Idempotency-Key' => 'ship'])->assertOk()->assertJson(['status' => 'dispatched']);
        $this->assertSame(['22.0000', '0.0000'], $this->balance($this->origin));
        $this->assertSame(['0.0000', '0.0000'], $this->balance($this->destination));

        $this->actingAsSanctum($this->destinationOperator);
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '5']], ['Idempotency-Key' => 'rec1'])->assertCreated()->assertJson(['status' => 'partial']);
        $this->assertSame(['5.0000', '0.0000'], $this->balance($this->destination));
        $this->assertSame(['22.0000', '0.0000'], $this->balance($this->origin));

        $show = $this->getJson("/api/traslados/$id")->assertOk();
        $this->assertSame(
            ['requested' => '8.0000', 'shipped' => '8.0000', 'in_transit' => '3.0000', 'received' => '5.0000', 'resolved' => '0.0000'],
            collect($show->json('data.lines.0'))->only(['requested', 'shipped', 'in_transit', 'received', 'resolved'])->all(),
        );

        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '3']], ['Idempotency-Key' => 'rec2'])->assertCreated()->assertJson(['status' => 'received']);
        $this->assertSame(['8.0000', '0.0000'], $this->balance($this->destination));
    }

    public function test_over_receipt_unknown_lines_and_wrong_states_are_rejected_without_moving_stock(): void
    {
        $id = $this->requested(8);
        $line = Transfer::findOrFail($id)->transferLines()->sole()->id;

        $this->actingAsSanctum($this->destinationOperator);
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '1']], ['Idempotency-Key' => 'early'])->assertUnprocessable();

        $this->actingAsSanctum($this->originOperator);
        $this->postJson("/api/traslados/$id/despachar", [], ['Idempotency-Key' => 'skip'])->assertUnprocessable();
        $this->advance($id, 'preparar', 'p');
        $this->advance($id, 'despachar', 's');

        $this->actingAsSanctum($this->destinationOperator);
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '9']], ['Idempotency-Key' => 'over'])->assertUnprocessable();
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line + 99 => '1']], ['Idempotency-Key' => 'foreign'])->assertUnprocessable();
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => ['abc' => '1']], ['Idempotency-Key' => 'nan'])->assertJsonValidationErrors('quantities');
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '0.00001']], ['Idempotency-Key' => 'scale'])->assertJsonValidationErrors('quantities.'.$line);
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '0']], ['Idempotency-Key' => 'zero'])->assertJsonValidationErrors('quantities');

        $this->assertSame(['0.0000', '0.0000'], $this->balance($this->destination));
        $this->assertSame('dispatched', Transfer::findOrFail($id)->status);
    }

    public function test_each_location_only_gets_its_own_actions(): void
    {
        $id = $this->requested(8);

        $this->actingAsSanctum($this->destinationOperator);
        $this->postJson("/api/traslados/$id/preparar", [], ['Idempotency-Key' => 'x1'])->assertForbidden();
        $this->actingAsSanctum($this->outsider);
        $this->postJson("/api/traslados/$id/preparar", [], ['Idempotency-Key' => 'x2'])->assertForbidden();
        $this->getJson("/api/traslados/$id")->assertForbidden();
        $this->actingAsSanctum($this->cashier);
        $this->getJson('/api/traslados')->assertForbidden();
        $this->postJson("/api/traslados/$id/preparar", [], ['Idempotency-Key' => 'x3'])->assertForbidden();

        $this->actingAsSanctum($this->originOperator);
        $this->assertSame(['prepare' => true, 'ship' => false, 'receive' => false, 'return' => false, 'loss' => false, 'cancel' => false],
            $this->getJson("/api/traslados/$id")->assertOk()->json('data.actions'));
        $this->postJson("/api/traslados/$id/cancelar", [], ['Idempotency-Key' => 'x4'])->assertForbidden();
        $this->advance($id, 'preparar', 'p');
        $this->advance($id, 'despachar', 's');
        $line = Transfer::findOrFail($id)->transferLines()->sole()->id;

        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '1']], ['Idempotency-Key' => 'x5'])->assertForbidden();
        $this->postJson("/api/traslados/$id/diferencias", ['kind' => 'loss', 'reason' => 'Rotura', 'quantities' => [$line => '1']], ['Idempotency-Key' => 'x6'])->assertForbidden();

        $this->actingAsSanctum($this->destinationOperator);
        $this->assertSame(['prepare' => false, 'ship' => false, 'receive' => true, 'return' => false, 'loss' => false, 'cancel' => false],
            $this->getJson("/api/traslados/$id")->assertOk()->json('data.actions'));
        $this->postJson("/api/traslados/$id/diferencias", ['kind' => 'return', 'reason' => 'Rotura', 'quantities' => [$line => '1']], ['Idempotency-Key' => 'x7'])->assertForbidden();
        $this->postJson("/api/traslados/$id/despachar", [], ['Idempotency-Key' => 'x8'])->assertForbidden();

        $this->actingAsSanctum($this->outsider);
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '1']], ['Idempotency-Key' => 'x9'])->assertForbidden();
        $this->assertSame([], $this->getJson('/api/traslados')->assertOk()->json('data'));

        $names = fn (User $user) => collect($this->actingAsSanctum($user)->getJson('/api/traslados')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$id], $names($this->originOperator));
        $this->assertSame([$id], $names($this->destinationOperator));
        $this->assertSame([$id], $names($this->admin));
        $this->actingAsSanctum($this->outsider)->getJson("/api/traslados?location_id=$this->origin")->assertForbidden();
    }

    public function test_difference_by_return_or_loss_closes_the_transfer_and_restores_only_the_return(): void
    {
        $id = $this->requested(10);
        $line = Transfer::findOrFail($id)->transferLines()->sole()->id;
        $this->actingAsSanctum($this->originOperator);
        $this->advance($id, 'preparar', 'p');
        $this->advance($id, 'despachar', 's');
        $this->actingAsSanctum($this->destinationOperator);
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '6']], ['Idempotency-Key' => 'r'])->assertCreated();

        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/traslados/$id/diferencias", ['kind' => 'return', 'quantities' => [$line => '2']], ['Idempotency-Key' => 'noreason'])->assertJsonValidationErrors('reason');
        $this->postJson("/api/traslados/$id/diferencias", ['kind' => 'other', 'reason' => 'x', 'quantities' => [$line => '2']], ['Idempotency-Key' => 'badkind'])->assertJsonValidationErrors('kind');
        $this->postJson("/api/traslados/$id/diferencias", ['kind' => 'return', 'reason' => 'Volvió en el camión', 'quantities' => [$line => '2']], ['Idempotency-Key' => 'ret'])
            ->assertCreated()->assertJson(['status' => 'partial']);
        $this->assertSame(['22.0000', '0.0000'], $this->balance($this->origin));
        $this->postJson("/api/traslados/$id/diferencias", ['kind' => 'loss', 'reason' => 'Caja dañada', 'quantities' => [$line => '2']], ['Idempotency-Key' => 'loss'])
            ->assertCreated()->assertJson(['status' => 'closed_with_difference']);

        $this->assertSame(['22.0000', '0.0000'], $this->balance($this->origin));
        $this->assertSame(['6.0000', '0.0000'], $this->balance($this->destination));
        $show = $this->getJson("/api/traslados/$id")->assertOk();
        $this->assertSame(['0.0000', '4.0000', '6.0000'], [$show->json('data.lines.0.in_transit'), $show->json('data.lines.0.resolved'), $show->json('data.lines.0.received')]);
        $this->assertCount(3, $show->json('data.receipts'));
        $this->postJson("/api/traslados/$id/diferencias", ['kind' => 'loss', 'reason' => 'Otra', 'quantities' => [$line => '1']], ['Idempotency-Key' => 'late'])->assertUnprocessable();
    }

    public function test_cancel_is_allowed_before_shipping_and_releases_the_reservation(): void
    {
        $id = $this->requested(8);
        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/traslados/$id/cancelar", [], ['Idempotency-Key' => 'c1'])->assertOk()->assertJson(['status' => 'cancelled']);
        $this->assertSame(['30.0000', '0.0000'], $this->balance($this->origin));

        $second = $this->requested(8, 'second');
        $this->actingAsSanctum($this->originOperator);
        $this->advance($second, 'preparar', 'p2');
        $this->assertSame(['30.0000', '8.0000'], $this->balance($this->origin));
        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/traslados/$second/cancelar", [], ['Idempotency-Key' => 'c2'])->assertOk();
        $this->assertSame(['30.0000', '0.0000'], $this->balance($this->origin));

        $third = $this->requested(8, 'third');
        $this->actingAsSanctum($this->originOperator);
        $this->advance($third, 'preparar', 'p3');
        $this->advance($third, 'despachar', 's3');
        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/traslados/$third/cancelar", [], ['Idempotency-Key' => 'c3'])->assertUnprocessable();
        $this->assertSame(['22.0000', '0.0000'], $this->balance($this->origin));
    }

    public function test_retries_do_not_repeat_movements(): void
    {
        $id = $this->requested(8);
        $line = Transfer::findOrFail($id)->transferLines()->sole()->id;
        $this->actingAsSanctum($this->originOperator);
        $first = $this->postJson("/api/traslados/$id/preparar", [], ['Idempotency-Key' => 'prep'])->assertOk();
        $this->postJson("/api/traslados/$id/preparar", [], ['Idempotency-Key' => 'prep'])->assertOk();
        $this->advance($id, 'despachar', 'ship');
        $this->advance($id, 'despachar', 'ship');
        $this->assertSame(['22.0000', '0.0000'], $this->balance($this->origin));

        $this->actingAsSanctum($this->destinationOperator);
        $one = $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '4']], ['Idempotency-Key' => 'rec'])->assertCreated();
        $two = $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '4']], ['Idempotency-Key' => 'rec'])->assertCreated();
        $this->assertSame($one->json('receipt_id'), $two->json('receipt_id'));
        $this->assertSame(['4.0000', '0.0000'], $this->balance($this->destination));
        $this->postJson("/api/traslados/$id/recepciones", ['quantities' => [$line => '2']], ['Idempotency-Key' => 'rec'])->assertUnprocessable();
        $this->assertSame(['4.0000', '0.0000'], $this->balance($this->destination));
        $this->assertSame('preparing', $first->json('status'));
    }

    public function test_web_pages_and_forms_work_for_each_role(): void
    {
        $this->actingAs($this->admin)->get('/traslados')->assertOk()->assertSee('Solicitar traslado');
        $this->actingAs($this->originOperator)->get('/traslados')->assertOk()->assertDontSee('Solicitar traslado');
        $this->actingAs($this->cashier)->get('/traslados')->assertForbidden();
        auth()->logout();
        $this->get('/traslados')->assertRedirect('/login');

        $response = $this->actingAs($this->admin)->post('/traslados', [
            'request_key' => 'web-1', 'origin_id' => $this->origin, 'destination_id' => $this->destination,
            'items' => [['product_id' => $this->product, 'quantity' => '8']],
        ]);
        $id = Transfer::firstOrFail()->id;
        $response->assertRedirect("/traslados/$id");
        $this->actingAs($this->admin)->get("/traslados/$id")->assertOk()->assertSee('Preparar en Bodega')->assertSee('Cancelar traslado');
        $this->actingAs($this->destinationOperator)->get("/traslados/$id")->assertOk()->assertDontSee('Preparar en Bodega');
        $this->actingAs($this->outsider)->get("/traslados/$id")->assertForbidden();

        $this->actingAs($this->originOperator)->post("/traslados/$id/preparar", ['request_key' => 'web-2'])->assertRedirect("/traslados/$id");
        $this->actingAs($this->originOperator)->post("/traslados/$id/despachar", ['request_key' => 'web-3'])->assertRedirect("/traslados/$id");
        $line = Transfer::findOrFail($id)->transferLines()->sole()->id;
        $this->actingAs($this->destinationOperator)->get("/traslados/$id")->assertOk()->assertSee('Registrar recepción');
        $this->actingAs($this->destinationOperator)->post("/traslados/$id/recepciones", ['request_key' => 'web-4', 'quantities' => [$line => '9']])
            ->assertSessionHasErrors('transfer');
        $this->actingAs($this->destinationOperator)->post("/traslados/$id/recepciones", ['request_key' => 'web-5', 'quantities' => [$line => '8']])->assertRedirect("/traslados/$id");
        $this->assertSame('received', Transfer::findOrFail($id)->status);
        $this->actingAs($this->admin)->get('/traslados?q=CLAVO', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Traslado #'.$id);
    }

    private function requested(int $quantity, string $key = 'request'): int
    {
        $this->actingAsSanctum($this->admin);

        return $this->postJson('/api/traslados', [
            'origin_id' => $this->origin, 'destination_id' => $this->destination,
            'items' => [['product_id' => $this->product, 'quantity' => (string) $quantity]],
        ], ['Idempotency-Key' => $key])->assertCreated()->json('transfer_id');
    }

    private function advance(int $id, string $step, string $key): void
    {
        $this->postJson("/api/traslados/$id/$step", [], ['Idempotency-Key' => $key])->assertOk();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function balance(int $location): array
    {
        $stock = app(Inventory::class)->balance($this->product, $location);

        return [bcadd((string) $stock->physical, '0', 4), bcadd((string) $stock->reserved, '0', 4)];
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
