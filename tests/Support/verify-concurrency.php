<?php

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\DispatchQr;
use App\FerreStock\DispatchService;
use App\FerreStock\Inventory;
use App\FerreStock\RuleViolation;
use App\FerreStock\SaleService;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function checkRace(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$sqlite = config('database.default') === 'sqlite';
if ($sqlite) {
    config(['database.connections.sqlite.transaction_mode' => 'IMMEDIATE', 'database.connections.sqlite.busy_timeout' => 20000]);
}
checkRace(app()->environment('testing') && ($sqlite ? str_ends_with(DB::connection()->getDatabaseName(), '_test.sqlite') : (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && str_ends_with(DB::connection()->getDatabaseName(), '_test'))), 'Usa una base aislada de pruebas.');

if (isset($argv[1])) {
    [$mode, $actorId, $documentId, $lineId, $location, $key] = array_slice($argv, 1);
    $actor = User::findOrFail($actorId);
    fwrite(STDOUT, "ready\n");
    fflush(STDOUT);
    try {
        app(Actor::class)->as($actor, 'console', function () use ($mode, $documentId, $lineId, $location, $key) {
            if ($mode === 'sale') {
                app(SaleService::class)->confirm((int) $documentId, [$lineId => [$location => 1]],
                    [['method' => 'cash', 'applied' => '1.00']], $key);
            } elseif ($mode === 'qr') {
                app(DispatchQr::class)->confirm($documentId, [$lineId => 1], $key);
            } else {
                app(DispatchService::class)->deliver((int) $documentId, [$lineId => 1], $key);
            }
        });
        exit(0);
    } catch (RuleViolation $e) {
        fwrite(STDOUT, $e->getMessage().PHP_EOL);
        exit(2);
    }
}

function race(array $commands, ?string $expectedRejection): void
{
    $processes = [];
    DB::beginTransaction();
    try {
        DB::table('operation_mutex')->where('id', 1)->lockForUpdate()->first();
        foreach ($commands as $arguments) {
            $process = new Process([PHP_BINARY, __FILE__, ...array_map(strval(...), $arguments)], timeout: 15);
            $processes[] = $process;
            $process->start();
            checkRace($process->waitUntil(fn (string $type, string $buffer) => $type === Process::OUT && str_contains($buffer, 'ready')),
                'Un proceso de prueba falló antes de iniciar la operación.');
        }
    } finally {
        DB::rollBack();
    }
    $codes = [];
    foreach ($processes as $process) {
        $codes[] = $process->wait();
        if ($process->getExitCode() === 2) {
            checkRace($expectedRejection !== null && str_contains($process->getOutput(), $expectedRejection), 'El rechazo no correspondió a la regla de negocio esperada.');
        }
    }
    sort($codes);
    checkRace($codes === ($expectedRejection === null ? [0, 0] : [0, 2]), 'Resultado inesperado de las operaciones concurrentes. '.json_encode($codes));
}

$run = bin2hex(random_bytes(5));
$admin = User::factory()->create(['role' => 'admin']);
$cashiers = User::factory()->count(2)->create(['role' => 'cashier']);
[$product, $location, $drafts] = app(Actor::class)->as($admin, 'console', function () use ($run) {
    $catalog = app(Catalog::class);
    $unit = $catalog->save(Unit::class, ['code' => 'U-'.$run, 'name' => 'Unidad', 'fractional' => false]);
    $product = $catalog->save(Product::class, ['sku' => 'P-'.$run, 'name' => 'Producto de concurrencia', 'unit_id' => $unit, 'price' => '1']);
    $location = $catalog->save(Location::class, ['code' => 'L-'.$run, 'name' => 'Tienda de concurrencia', 'kind' => 'store']);
    $customer = $catalog->save(Customer::class, ['code' => 'C-'.$run, 'name' => 'Mostrador', 'kind' => 'counter']);
    app(Inventory::class)->adjust($product, $location, 'initial', 1, 'Prueba de concurrencia', $run);
    $drafts = [];
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $id = app(SaleService::class)->draft($customer, [['product_id' => $product, 'quantity' => 1]]);
        $drafts[] = Sale::findOrFail($id);
    }

    return [$product, $location, $drafts];
});

race([
    ['sale', $cashiers[0]->id, $drafts[0]->id, $drafts[0]->saleLines()->sole()->id, $location, $run],
    ['sale', $cashiers[1]->id, $drafts[1]->id, $drafts[1]->saleLines()->sole()->id, $location, $run],
], 'Existencia disponible insuficiente');

$saleIds = array_map(fn (Sale $sale) => $sale->id, $drafts);
checkRace(Payment::whereIn('sale_id', $saleIds)->count() === 1, 'Se esperaba un solo cobro.');
$dispatch = Dispatch::whereIn('sale_id', $saleIds)->sole();
app(Actor::class)->as($admin, 'console', function () use ($dispatch) {
    app(DispatchService::class)->start($dispatch->id);
    app(DispatchService::class)->ready($dispatch->id);
});
$line = $dispatch->dispatchLines()->sole()->id;

race([
    ['delivery', $cashiers[0]->id, $dispatch->id, $line, $location, $run],
    ['delivery', $cashiers[1]->id, $dispatch->id, $line, $location, $run],
], 'El despacho no está listo para entregar');

$balance = app(Inventory::class)->balance($product, $location);
checkRace($dispatch->deliveries()->count() === 1 && $balance->physical === '0.0000' && $balance->reserved === '0.0000',
    'Se esperaba una sola salida y el saldo final en cero.');
fwrite(STDOUT, "Concurrencia verificada: un cobro y una entrega sobre la última unidad.\n");

$commands = app(Actor::class)->as($admin, 'console', function () use ($drafts, $location, $product, $run, $cashiers) {
    app(Inventory::class)->adjust($product, $location, 'count', 2, 'Prueba de turnos', 'count-'.$run);
    $commands = [];
    foreach ($cashiers as $cashier) {
        $id = app(SaleService::class)->draft($drafts[0]->customer_id, [['product_id' => $product, 'quantity' => 1]]);
        $commands[] = ['sale', $cashier->id, $id, Sale::findOrFail($id)->saleLines()->sole()->id, $location, 'queue-'.$run];
    }

    return $commands;
});
race($commands, null);
$turns = Dispatch::whereIn('sale_id', array_column($commands, 2))->get();
checkRace($turns->count() === 2 && $turns->pluck('queue_number')->unique()->count() === 2, 'Dos ventas simultáneas deben tener turnos distintos.');
$target = $turns->first();
$token = app(Actor::class)->as($admin, 'console', function () use ($target) {
    app(DispatchService::class)->start($target->id);
    app(DispatchService::class)->ready($target->id);

    return app(DispatchQr::class)->issue($target->id);
});
$detail = $target->dispatchLines()->sole()->id;
race([['qr', $admin->id, $token, $detail, $location, 'one'], ['qr', $admin->id, $token, $detail, $location, 'two']], 'revocado');
$stock = app(Inventory::class)->balance($product, $location);
checkRace($target->deliveries()->count() === 1 && $stock->physical === '1.0000' && $stock->reserved === '1.0000', 'El QR debe provocar una sola salida.');
fwrite(STDOUT, "Turnos concurrentes distintos y una sola entrega por QR.\n");
