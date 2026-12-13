<?php

namespace Tests\Feature;

use App\FerreStock\Catalog;
use App\FerreStock\Inventory;
use App\FerreStock\LinePricing;
use App\FerreStock\PurchaseService;
use App\FerreStock\QuoteService;
use App\FerreStock\RuleViolation;
use App\FerreStock\SaleService;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Provider;
use App\Models\PurchaseLine;
use App\Models\QuoteLine;
use App\Models\SaleLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($admin, 'web');
        $this->withToken($admin->createToken('Pruebas')->plainTextToken);
        $this->unit = app(Catalog::class)->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
    }

    public function test_image_lifecycle_and_failed_replacement(): void
    {
        $disk = Storage::fake('product_images', ['url' => '/media']);
        $url = '/api/catalogos/productos';
        $id = $this->postJson($url, ['sku' => 'A', 'name' => 'Cable', 'unit_id' => $this->unit, 'price' => '10'])->assertCreated()->assertJsonPath('data.image_url', null)->json('data.id');
        $file = fn () => UploadedFile::fake()->createWithContent('cable.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        $this->patchJson("$url/$id", ['image' => UploadedFile::fake()->createWithContent('x.png', 'not image')])->assertUnprocessable();
        $this->patchJson("$url/$id", ['image' => $file()])->assertOk();
        $old = Product::findOrFail($id)->image_path;
        $disk->assertExists($old);
        $this->patchJson("$url/$id", ['image' => $file(), 'price' => '-1'])->assertUnprocessable();
        $this->assertSame([$old], $disk->allFiles());
        $response = $this->patchJson("$url/$id", ['image' => $file()])->assertOk();
        $new = Product::findOrFail($id)->image_path;
        $response->assertJsonPath('data.image_url', $disk->url($new));
        $this->getJson('/api/pos')->assertOk()->assertJsonPath('products.0.image_url', $disk->url($new))->assertJsonMissingPath('products.0.image_path');
        $this->get('/catalogos/productos')->assertOk()->assertSee('src="'.$disk->url($new).'"', false);
        $disk->assertMissing($old);
        $this->get($disk->url($new))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->deleteJson("$url/$id")->assertNoContent();
        $disk->assertExists($new);
        $this->postJson("$url/$id/restaurar")->assertOk()->assertJsonPath('data.image_url', $disk->url($new));
        $disk->assertExists($new);
    }

    public function test_exact_scan_check_digits_and_uniqueness_in_trash(): void
    {
        $id = app(Catalog::class)->save(Product::class, ['sku' => 'P', 'name' => 'Producto', 'unit_id' => $this->unit, 'price' => '10']);
        $url = '/api/catalogos/presentaciones';
        $fields = ['product_id' => $id, 'code' => 'X', 'name' => 'Caja', 'factor' => 12, 'fractional' => false, 'barcode' => '0036000291452'];
        $pack = $this->postJson($url, $fields)->assertCreated()->assertJsonPath('data.barcode', '0036000291452')->json('data.id');
        $this->getJson("$url/barras/0036000291452")->assertOk()->assertJsonPath('data.unit_price', '120.00')->assertJsonPath('data.factor', '12.0000')->assertJsonPath('data.presentation_id', $pack);
        $this->getJson("$url/barras/003600")->assertNotFound();
        $this->patchJson("$url/$pack", ['barcode' => '0036000291453'])->assertUnprocessable();
        $fields['code'] = 'Y';
        $this->postJson($url, $fields)->assertUnprocessable();
        $this->deleteJson("$url/$pack")->assertNoContent();
        $this->postJson($url, $fields)->assertUnprocessable();
        $this->getJson("$url/barras/0036000291452")->assertNotFound();
        foreach (['96385074', '036000291452', 'FS-001'] as $barcode) {
            $this->postJson($url, ['barcode' => $barcode, 'code' => $barcode] + $fields)->assertCreated();
        }
    }

    public function test_product_search_filters_and_permanent_sku_across_trash(): void
    {
        $catalog = app(Catalog::class);
        $category = $catalog->save(Category::class, ['code' => 'TOR', 'name' => 'Tornillería']);
        $brand = $catalog->save(Brand::class, ['code' => 'FER', 'name' => 'Ferremarca']);
        $url = '/api/catalogos/productos';
        $fields = ['sku' => 'TOR-06', 'name' => 'Tornillo hexagonal', 'unit_id' => $this->unit, 'category_id' => $category, 'brand_id' => $brand, 'price' => '2.50'];
        $id = $this->postJson($url, $fields)->assertCreated()->assertJsonPath('data.price', '2.50')->json('data.id');
        $this->postJson($url, array_replace($fields, ['sku' => 'TOR-08', 'active' => false]))->assertCreated();
        $this->postJson($url, array_replace($fields, ['sku' => 'TOR-10', 'brand_id' => null]))->assertCreated();
        $this->postJson($url, array_replace($fields, ['sku' => 'TOR-12', 'category_id' => null]))->assertCreated();

        $this->getJson("$url?q=TOR-06")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("$url?q=hexagonal&category_id=$category&brand_id=$brand&active=1")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->patchJson("$url/$id", ['sku' => 'NUEVO'])->assertUnprocessable();
        $otherUnit = $catalog->save(Unit::class, ['code' => 'OTRA', 'name' => 'Otra unidad']);
        $this->patchJson("$url/$id", ['unit_id' => $otherUnit])->assertUnprocessable();
        $this->patchJson("$url/$id", ['price' => '2.555'])->assertUnprocessable();
        $this->deleteJson("$url/$id")->assertNoContent();
        $this->postJson($url, $fields)->assertUnprocessable();
        $this->getJson("$url/papelera?q=TOR-06")->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("$url/$id/restaurar")->assertOk()->assertJsonPath('data.sku', 'TOR-06');
    }

    public function test_web_forms_and_presentation_owner_restore(): void
    {
        $this->get('/catalogos/productos/crear')->assertOk()->assertSee('Unidad base permanente');
        $this->post('/catalogos/productos', ['sku' => 'CLA', 'name' => 'Clavos', 'unit_id' => $this->unit, 'price' => '3.00'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $product = Product::where('sku', 'CLA')->sole();
        $this->get('/catalogos/productos?q=CLA')->assertOk()->assertSee('Clavos')->assertSee('Presentaciones');
        $this->get("/catalogos/productos/$product->id/editar")->assertOk()->assertSee('SKU permanente');
        $this->get("/catalogos/presentaciones/crear?product_id=$product->id")->assertOk()->assertSee('CLA · Clavos');
        $url = '/api/catalogos/presentaciones';
        $fields = ['code' => 'CAJA', 'name' => 'Caja de clavos', 'product_id' => $product->id, 'factor' => '12', 'fractional' => false];
        $this->postJson($url, array_replace($fields, ['factor' => '0']))->assertUnprocessable();
        $this->postJson($url, array_replace($fields, ['product_id' => $product->id + 1]))->assertUnprocessable();
        $saved = $this->post('/catalogos/presentaciones', $fields);
        $saved->assertRedirect()->assertSessionHasNoErrors();
        $this->get($saved->headers->get('Location'))->assertOk()->assertSee('Caja de clavos');
        $id = $product->presentations()->sole()->id;
        $other = app(Catalog::class)->save(Product::class, ['sku' => 'OTRO', 'name' => 'Otro', 'unit_id' => $this->unit, 'price' => '1']);
        $this->postJson($url, array_replace($fields, ['product_id' => $other]))->assertCreated();
        $this->patchJson("$url/$id", ['product_id' => $other])->assertUnprocessable();
        $this->getJson("$url?q=CLA&product_id=$product->id")->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("$url/$id")->assertNoContent();
        $this->postJson($url, $fields)->assertUnprocessable();
        $this->get('/catalogos/presentaciones/papelera')->assertOk()->assertSee('Caja de clavos');
        $this->postJson("$url/$id/restaurar")->assertOk()->assertJsonPath('data.factor', '12.0000');
    }

    public function test_catalog_edits_preserve_a_confirmed_sale_snapshot(): void
    {
        $catalog = app(Catalog::class);
        $customer = $catalog->save(Customer::class, ['code' => 'C', 'name' => 'Mostrador', 'kind' => 'counter']);
        $location = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store']);
        $product = $this->postJson('/api/catalogos/productos', [
            'sku' => 'CLA', 'name' => 'Clavo', 'description' => 'Clavo original', 'unit_id' => $this->unit, 'price' => '2.00',
        ])->assertCreated()->json('data.id');
        $presentation = $this->postJson('/api/catalogos/presentaciones', [
            'product_id' => $product, 'code' => 'CAJA', 'name' => 'Caja de doce', 'factor' => '12', 'fractional' => false,
        ])->assertCreated()->json('data.id');

        app(Inventory::class)->adjust($product, $location, 'initial', 40, 'Existencia inicial', 'initial');
        $sales = app(SaleService::class);
        $items = ['product_id' => $product, 'presentation_id' => $presentation, 'quantity' => '2'];
        $sale = $sales->draft($customer, [$items]);
        $line = SaleLine::where('sale_id', $sale)->sole();
        $this->assertSame('24.0000', $line->base_quantity);
        $sales->confirm($sale, [$line->id => [$location => 24]], [['method' => 'cash', 'applied' => '48.00']], 'confirm');

        $quotes = app(QuoteService::class);
        $quote = $quotes->draft($customer, now()->addDay()->toDateString(), [$items]);
        $quotes->transition($quote, 'accepted');
        $quoteLine = QuoteLine::where('quote_id', $quote)->sole();
        $provider = $catalog->save(Provider::class, ['code' => 'PROV', 'name' => 'Proveedor']);
        $purchases = app(PurchaseService::class);
        $purchase = $purchases->draft($provider, [$items + ['unit_cost' => '15.00']]);
        $purchases->approve($purchase);
        $purchaseLine = PurchaseLine::where('purchase_id', $purchase)->sole();
        $quoteSnapshot = $quoteLine->getAttributes();
        $purchaseSnapshot = $purchaseLine->getAttributes();

        $this->patchJson("/api/catalogos/productos/$product", ['price' => '3.00', 'name' => 'Clavo actualizado', 'description' => 'Descripción nueva'])->assertOk();
        $this->patchJson("/api/catalogos/presentaciones/$presentation", ['factor' => '10', 'name' => 'Caja de diez'])->assertOk();
        $line->refresh();
        $this->assertSame(['CLA', 'Clavo', 'Clavo original', 'Caja de doce', '12.0000', '24.0000', '24.00', '48.00'], [
            $line->product_sku, $line->product_name, $line->description, $line->unit_label,
            $line->factor, $line->base_quantity, $line->unit_price, $line->subtotal,
        ]);
        $this->assertSame($quoteSnapshot, $quoteLine->fresh()->getAttributes());
        $this->assertSame($purchaseSnapshot, $purchaseLine->fresh()->getAttributes());

        $current = app(LinePricing::class)->build($items);
        $this->assertSame('20.0000', $current['base_quantity']);
        $this->assertSame('60.00', $current['subtotal']);
    }

    public function test_line_pricing_rejects_fractions_of_indivisible_packages_and_base_units(): void
    {
        $product = app(Catalog::class)->save(Product::class, ['sku' => 'U', 'name' => 'Producto entero', 'unit_id' => $this->unit, 'price' => '1']);
        $url = '/api/catalogos/presentaciones';
        foreach ([
            ['code' => 'CAJA', 'factor' => '12', 'fractional' => false, 'quantity' => '0.5'],
            ['code' => 'PAQUETE', 'factor' => '3', 'fractional' => true, 'quantity' => '0.5'],
        ] as $example) {
            $quantity = $example['quantity'];
            unset($example['quantity']);
            $id = $this->postJson($url, $example + ['product_id' => $product, 'name' => $example['code']])->assertCreated()->json('data.id');
            try {
                app(LinePricing::class)->build(['product_id' => $product, 'presentation_id' => $id, 'quantity' => $quantity]);
                $this->fail('La línea aceptó una fracción inválida.');
            } catch (RuleViolation $exception) {
                $this->assertSame('La unidad no permite fracciones.', $exception->getMessage());
            }
        }
    }
}
