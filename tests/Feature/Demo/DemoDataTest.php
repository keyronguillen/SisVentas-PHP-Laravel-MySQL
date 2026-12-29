<?php

namespace Tests\Feature\Demo;

use App\Actions\Sales\RegisterSale;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    private function sell(?Customer $customer, Product ...$products): Sale
    {
        return app(RegisterSale::class)->handle($this->admin, ['customer_id' => $customer?->id, 'receipt_type' => 'ticket', 'payments' => [['method' => 'cash', 'detail' => null, 'amount' => null]]], array_values(array_map(
            fn (Product $product): array => ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => $product->price, 'discount' => '0', 'tax_rate' => $product->effectiveTaxRate()],
            $products,
        )));
    }

    private function realProduct(): Product
    {
        $product = Product::factory()->create();
        $product->stock = 5;
        $product->save();

        return $product;
    }

    public function test_examples_load_with_consistent_stock_and_are_fully_removed(): void
    {
        $customer = Customer::factory()->create();
        $category = Category::factory()->create(['name' => 'Bebidas']);

        $this->artisan('demo:cargar')->assertSuccessful();

        $this->assertGreaterThan(200, Sale::count());
        $this->assertSame(0, Sale::where('created_at', '>', now())->count());
        $this->assertSame(1, Category::where('name', 'Bebidas')->count());

        // El stock de cada artículo es lo comprado menos lo vendido y no anulado.
        foreach (Product::all() as $product) {
            $bought = DB::table('purchase_items')->where('product_id', $product->id)->sum('quantity');
            $sold = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_id')->whereNull('cancelled_at')->where('product_id', $product->id)->sum('quantity');
            $this->assertSame((int) $bought - (int) $sold, $product->stock, $product->name);
        }

        // Lo cobrado cuadra con los pagos, y hay ventas a crédito pendientes.
        foreach (Sale::with('payments')->get() as $sale) {
            $this->assertSame(0, bccomp($sale->paid, $sale->payments->reduce(fn (string $sum, $payment): string => bcadd($sum, $payment->amount, 2), '0'), 2));
        }

        $this->assertGreaterThan(0, Sale::whereRaw(Sale::DUE.' > 0')->count());
        $this->assertSame(0, Sale::whereRaw(Sale::DUE.' < 0')->count());

        // Igual con los proveedores: hay deudas, y ningún pago con fecha futura.
        foreach (Purchase::with('payments')->get() as $purchase) {
            $this->assertSame(0, bccomp($purchase->paid, $purchase->payments->reduce(fn (string $sum, $payment): string => bcadd($sum, $payment->amount, 2), '0'), 2));
        }

        $this->assertGreaterThan(0, Purchase::whereRaw(Purchase::DUE.' > 0')->count());
        $this->assertSame(0, DB::table('purchase_payments')->where('paid_at', '>', now())->count());

        // Cada documento lleva la fecha simulada de su venta, y cada anulación su nota.
        $this->assertSame(0, DB::table('documents')->join('sales', 'sales.id', '=', 'sale_id')->where('type', 'ticket')->whereColumn('issued_at', '!=', 'sales.created_at')->count());
        $this->assertSame(Sale::whereNotNull('cancelled_at')->count(), DB::table('documents')->where('type', 'credit_note')->count());

        $this->artisan('demo:cargar')->expectsOutputToContain('ya están cargados')->assertFailed();
        $this->artisan('demo:borrar')->expectsConfirmation('¿Continuar? No se puede deshacer.', 'yes')->assertSuccessful();

        $this->assertSame([0, 0, 0, 0], [Sale::count(), Purchase::count(), Product::count(), Supplier::count()]);
        $this->assertSame(0, DB::table('demo_records')->count() + DB::table('sale_items')->count() + DB::table('purchase_items')->count());
        $this->assertSame(0, DB::table('receipt_sequences')->count() + DB::table('documents')->count());
        $this->assertTrue(Customer::sole()->is($customer));
        $this->assertTrue(Category::sole()->is($category));
        $this->artisan('demo:borrar')->expectsOutput('No hay datos de ejemplo.')->assertSuccessful();
    }

    public function test_deleting_keeps_everything_a_real_record_uses(): void
    {
        $this->artisan('demo:cargar')->assertSuccessful();
        $demo = Product::where('stock', '>', 2)->orderBy('id')->firstOrFail();
        $demoCustomer = Customer::firstOrFail();
        $real = $this->realProduct();
        $real->update(['category_id' => $demo->category_id]);
        $realCustomer = Customer::factory()->create();

        $practice = $this->sell($realCustomer, $demo);
        $mixed = $this->sell($demoCustomer, $demo, $real);
        $own = $this->sell(null, $real);

        $this->artisan('demo:borrar --si')->expectsOutputToContain('Se conservan 3 registros')->assertSuccessful();

        $this->assertModelMissing($practice);
        $this->assertSame([$mixed->id, $own->id], Sale::orderBy('id')->pluck('id')->all());
        $this->assertSame(2, $mixed->items()->count());
        $this->assertSame(3, $real->refresh()->stock);
        $this->assertTrue($real->is_active);
        $this->assertFalse($demo->refresh()->is_active);
        $this->assertSame(2, Product::count());
        $this->assertEqualsCanonicalizing([$demoCustomer->id, $realCustomer->id], Customer::pluck('id')->all());
    }

    public function test_examples_never_mix_with_real_operations(): void
    {
        $this->sell(null, $this->realProduct());

        $this->artisan('demo:cargar')->expectsOutputToContain('se mezclarían')->assertFailed();

        $this->assertSame([1, 1, 0], [Sale::count(), Product::count(), DB::table('demo_records')->count()]);
    }

    public function test_answering_no_deletes_nothing(): void
    {
        $this->artisan('demo:cargar')->assertSuccessful();
        $sales = Sale::count();

        $this->artisan('demo:borrar')->expectsConfirmation('¿Continuar? No se puede deshacer.', 'no')->assertFailed();

        $this->assertSame($sales, Sale::count());
    }

    public function test_loading_needs_an_administrator(): void
    {
        $this->admin->delete();

        $this->artisan('demo:cargar')->assertFailed();
        $this->assertSame(0, Product::count());
    }
}
