<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\RuleViolation;
use App\Models\BinAllocation;
use App\Models\Customer;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Movement;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\Provider;
use App\Models\PurchaseLine;
use App\Models\Stock;
use App\Models\StorageBin;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeedersTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_PASSWORD = 'clave-de-prueba-admin';

    private const CASHIER_PASSWORD = 'clave-de-prueba-caja';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('product_images');
        config([
            'filesystems.product_disk' => 'product_images',
            'seeding.email_domain' => 'ferrestock.test',
            'seeding.admin_email' => null,
            'seeding.allow_demo' => false,
            'seeding.passwords' => ['admin' => self::ADMIN_PASSWORD, 'caja01' => self::CASHIER_PASSWORD],
        ]);
    }

    public function test_the_default_seeder_loads_only_operational_data(): void
    {
        $this->seed();

        $this->assertDatabaseCount('units', 19);
        $this->assertDatabaseCount('categories', 15);
        $this->assertDatabaseCount('brands', 19);
        $this->assertSame(['BOD-001', 'BOD-002', 'TDA-001'], Location::orderBy('code')->pluck('code')->all());
        $this->assertSame(144, StorageBin::count());
        $this->assertSame(['CLI-001'], Customer::pluck('code')->all());
        $this->assertSame(8, User::count());
        $this->assertSame(0, Product::count() + Provider::count() + Stock::count());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_it_refuses_to_start_without_an_administrator_password(): void
    {
        config(['seeding.passwords' => []]);

        $this->expectException(RuleViolation::class);

        $this->seed();
    }

    public function test_only_staff_with_a_password_can_sign_in(): void
    {
        $this->seed();

        $this->post('/login', ['email' => 'caja01@ferrestock.test', 'password' => self::CASHIER_PASSWORD])
            ->assertRedirect(route('inicio'));
        $this->assertSame(['admin@ferrestock.test', 'caja01@ferrestock.test'], User::where('active', true)->orderBy('email')->pluck('email')->all());
        $this->assertSame(2, User::where('role', 'cashier')->count());
        $this->assertSame(4, User::where('role', 'warehouse')->count());
    }

    public function test_warehouse_staff_are_limited_to_their_assigned_warehouse(): void
    {
        $this->seed();
        $user = User::where('email', 'bodega03@ferrestock.test')->sole();
        $this->assertSame(['BOD-002'], $user->locations->pluck('code')->all());
        $this->assertSame(5, LocationUser::count());
        $this->assertSame(['TDA-001'], User::where('role', 'display')->sole()->locations->pluck('code')->all());

        $this->artisan('ferrestock:habilitar-usuario', ['email' => $user->email])
            ->expectsQuestion('Nombre completo', 'Persona Real')
            ->expectsQuestion('Correo de acceso', 'persona.real@ferrestock.test')
            ->expectsQuestion('Contraseña nueva (12 caracteres o más)', 'clave-propia-segura')
            ->expectsQuestion('Repite la contraseña', 'clave-propia-segura')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue($user->active);
        $this->assertTrue(Hash::check('clave-propia-segura', $user->password));
        $actor = app(Actor::class);
        $locations = Location::pluck('id', 'code');
        $actor->as($user, 'console', fn () => $actor->authorize(['warehouse'], $locations['BOD-002']));

        $this->expectException(AuthorizationException::class);
        $actor->as($user, 'console', fn () => $actor->authorize(['warehouse'], $locations['BOD-001']));
    }

    public function test_running_again_keeps_passwords_status_and_renamed_accounts(): void
    {
        $this->seed();
        $admin = User::where('role', 'admin')->sole();
        DB::table('users')->where('email', 'caja02@ferrestock.test')->update(['email' => 'nueva.persona@ferrestock.test']);
        config(['seeding.passwords' => ['admin' => 'otra-clave-distinta', 'caja01' => 'otra-clave-para-caja', 'caja02' => 'clave-para-caja-dos']]);

        $this->seed();

        $this->assertSame(8, User::count());
        $this->assertSame($admin->password, $admin->fresh()->password);
        $this->assertTrue(Hash::check(self::CASHIER_PASSWORD, User::where('email', 'caja01@ferrestock.test')->value('password')));
        $this->assertFalse(User::where('email', 'nueva.persona@ferrestock.test')->sole()->active);
    }

    public function test_the_demo_loads_a_coherent_catalog_and_inventory(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(100, Product::count());
        $this->assertSame(100, Product::distinct()->count('sku'));
        $this->assertSame(0, Product::whereNull('category_id')->orWhereNull('brand_id')->orWhere('price', '<=', 0)->count());
        $this->assertSame(15, Provider::count());
        $this->assertSame(30, Customer::count());
        $this->assertSame(0, Product::whereDoesntHave('productProviders')->count());
        $this->assertSame(Presentation::count(), Presentation::distinct()->count('barcode'));
        $this->assertSame(0, Presentation::whereNull('barcode')->count());
        $this->assertSame(0, DB::table('sales')->count() + DB::table('reservations')->count() + DB::table('dispatches')->count());

        $units = Unit::all()->keyBy('id');
        foreach (Stock::with('product')->get() as $stock) {
            $this->assertSame($stock->physical, Movement::where(['product_id' => $stock->product_id, 'location_id' => $stock->location_id])
                ->get()->reduce(fn (string $sum, Movement $movement) => bcadd($sum, $movement->physical_delta, 4), '0.0000'));
            $allocated = BinAllocation::where('stock_id', $stock->id)->get()->reduce(fn (string $sum, BinAllocation $row) => bcadd($sum, $row->quantity, 4), '0.0000');
            $this->assertSame($stock->physical, $allocated);
            if (! $units[$stock->product->unit_id]->fractional) {
                $this->assertSame(0, bccomp($stock->physical, bcadd($stock->physical, '0', 0), 4));
            }
        }
        $this->assertTrue(Stock::where('physical', 0)->where('minimum', '>', 0)->exists());
        $this->assertTrue(Stock::where('physical', '>', 0)->whereColumn('physical', '<', 'minimum')->exists());
        $this->assertSame(0, PurchaseLine::whereColumn('received', '<>', 'base_quantity')->count());
    }

    public function test_every_manifest_image_is_copied_to_the_product_disk_without_downloading(): void
    {
        $manifest = json_decode(file_get_contents(database_path('seeders/assets/products/manifest.json')), true);

        $this->seed(DemoSeeder::class);

        $this->assertSame(count($manifest['images']), Product::whereNotNull('image_path')->count());
        foreach (Product::whereNotNull('image_path')->pluck('image_path') as $path) {
            Storage::disk('product_images')->assertExists($path);
        }
        foreach ($manifest['images'] as $image) {
            $this->assertNotEmpty($image['source_url']);
            $this->assertNotEmpty($image['license']);
        }
    }

    public function test_running_the_demo_again_duplicates_nothing_and_keeps_changes(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::where('role', 'admin')->sole();
        $product = Product::where('sku', 'CON-001')->sole();
        $trashed = Product::where('sku', 'CAR-006')->sole();
        app(Actor::class)->as($admin, 'console', function () use ($product, $trashed): void {
            app(Catalog::class)->save(Product::class, ['price' => '999.00', 'name' => 'Cemento editado'], $product->id);
            app(Catalog::class)->trash(Product::class, $trashed->id);
        });
        $counts = $this->counts();

        $this->seed(DemoSeeder::class);

        $this->assertSame($counts, $this->counts());
        $this->assertSame('999.00', $product->fresh()->price);
        $this->assertSame('Cemento editado', $product->fresh()->name);
        $this->assertTrue($trashed->fresh()->trashed());
    }

    public function test_production_needs_explicit_permission_for_demo_data(): void
    {
        $this->app['env'] = 'production';

        try {
            // Se invoca directo: db:seed pediría además confirmación interactiva en producción.
            app(DemoSeeder::class)->setContainer($this->app)->__invoke();
            $this->fail('La demo se cargó en producción sin permiso.');
        } catch (RuleViolation) {
            $this->assertSame(0, Product::count() + User::count());
        }
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(['users', 'locations', 'storage_bins', 'products', 'presentations', 'providers', 'product_providers', 'customers',
            'purchases', 'purchase_lines', 'receipts', 'stocks', 'movements', 'bin_allocations'])
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    }
}
