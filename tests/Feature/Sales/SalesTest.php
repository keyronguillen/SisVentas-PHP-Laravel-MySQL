<?php

namespace Tests\Feature\Sales;

use App\Actions\Sales\RegisterSale;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sisventas.tax_rate' => '13']);
        $this->seller = User::factory()->create(['role' => Role::Seller]);
        $this->actingAs($this->seller);
    }

    private function product(int $stock = 10, string $price = '2.50'): Product
    {
        $product = Product::factory()->create(['price' => $price]);
        $product->stock = $stock;
        $product->save();

        return $product;
    }

    private function form(Product ...$products): Testable
    {
        $form = Livewire::test('pages::sales.create');

        foreach ($products as $product) {
            $form->call('addProduct', $product->id);
        }

        return $form;
    }

    private function sale(Product $product, int $quantity = 1): Sale
    {
        return app(RegisterSale::class)->handle($this->seller, ['customer_id' => null, 'receipt_type' => 'ticket', 'payments' => [['method' => 'cash', 'detail' => null, 'amount' => null]]], [
            ['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => '2.50', 'discount' => '0', 'tax_rate' => $product->effectiveTaxRate()],
        ]);
    }

    public function test_registering_a_sale_removes_stock_and_stores_exact_totals(): void
    {
        $coffee = $this->product(10, '2.35');
        $soap = $this->product(3, '0.10');
        $customer = Customer::factory()->create();

        $this->form($coffee, $soap)
            ->set('customer_id', (string) $customer->id)
            ->set('items.0.quantity', '10')
            ->set('items.0.discount', '1.50')
            ->set('items.1.quantity', '3')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('sales.show', Sale::sole()));

        $sale = Sale::sole();
        // 23,50 - 1,50 + 0,30 = 22,30; 13 % = 2,899.
        $this->assertSame(['22.30', '2.90', '25.20'], [$sale->subtotal, $sale->tax, $sale->total]);
        $this->assertSame([['rate' => '13.00', 'tax' => '2.90']], $sale->document()->taxes());
        $this->assertTrue($sale->customer?->is($customer));
        $this->assertTrue($sale->user->is($this->seller));
        $this->assertSame([0, 0], [$coffee->refresh()->stock, $soap->refresh()->stock]);

        $this->get(route('sales.show', $sale))->assertOk()->assertSee($coffee->name);
        $this->get(route('sales.index'))->assertOk()->assertSee($customer->name);
        $this->get(route('sales.receipt', $sale))->assertOk()->assertSee($customer->document_number)->assertDontSee('ANULADA');
    }

    public function test_a_sale_does_not_need_a_customer(): void
    {
        $this->form($this->product())->call('save')->assertHasNoErrors();

        $this->assertNull(Sale::sole()->customer_id);
        $this->get(route('sales.show', Sale::sole()))->assertSee('Cliente general');
    }

    public function test_selling_more_than_the_stock_changes_nothing(): void
    {
        $plenty = $this->product(10);
        $scarce = $this->product(2);
        $empty = $this->product(0);

        $this->form($plenty, $scarce, $empty)->set('items.1.quantity', '3')->call('save')
            ->assertHasErrors(['items.1.quantity', 'items.2.quantity'])
            ->assertHasNoErrors('items.0.quantity')
            ->assertSee('Solo quedan 2.')->assertSee('Sin stock.')
            ->set('items.1.quantity', '2')
            ->assertHasNoErrors('items.1.quantity')
            ->assertHasErrors('items.2.quantity');

        $this->assertSame(0, Sale::count());
        $this->assertSame([10, 2, 0], [$plenty->refresh()->stock, $scarce->refresh()->stock, $empty->refresh()->stock]);
    }

    public function test_the_seller_cannot_change_the_price(): void
    {
        $product = $this->product(5, '100.00');

        $this->form($product)->set('items.0.unit_price', '0.01')->call('save')
            ->assertHasErrors('items.0.unit_price')
            ->assertSet('items.0.unit_price', '100.00');

        $this->assertSame(0, Sale::count());
    }

    public function test_a_price_change_must_be_seen_before_selling(): void
    {
        $product = $this->product(5, '10.00');
        $form = $this->form($product);
        $product->update(['price' => '12.00']);

        $form->call('save')->assertHasErrors('items.0.unit_price');
        $form->call('save')->assertHasNoErrors();

        $this->assertSame('12.00', Sale::sole()->subtotal);
    }

    public function test_later_price_changes_do_not_alter_past_sales(): void
    {
        $product = $this->product();
        $sale = $this->sale($product, 2);
        $product->update(['price' => '99.00']);

        $this->assertSame('5.00', $sale->refresh()->subtotal);
        $this->assertSame('5.00', $sale->items->sole()->total());
    }

    #[TestWith(['items.0.quantity', '0'])]
    #[TestWith(['items.0.quantity', '1.5'])]
    #[TestWith(['items.0.discount', '-1'])]
    #[TestWith(['items.0.discount', '2.51'])]
    #[TestWith(['items.0.product_id', 999999])]
    #[TestWith(['customer_id', '999999'])]
    #[TestWith(['receipt_type', 'inventado'])]
    #[TestWith(['payments.0.method', 'sinpe'])]
    #[TestWith(['payments.0.method', ''])]
    public function test_invalid_values_are_rejected(string $field, mixed $value): void
    {
        $this->form($this->product())->set($field, $value)->call('save')->assertHasErrors($field);
        $this->assertSame(0, Sale::count());
    }

    public function test_empty_sales_and_inactive_products_are_rejected(): void
    {
        $this->form()->call('save')->assertHasErrors('items');

        $product = $this->product();
        $form = $this->form($product);
        $product->is_active = false;
        $product->save();

        $form->call('save')->assertHasErrors('items.0.product_id');
        $this->assertSame(10, $product->refresh()->stock);
    }

    public function test_an_admin_cancels_a_sale_and_the_stock_returns_only_once(): void
    {
        $product = $this->product(10);
        $sale = $this->sale($product, 4);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $page = Livewire::test('pages::sales.show', ['sale' => $sale])->call('cancel')->assertHasNoErrors()->assertSee('Anulada');
        $this->assertSame(10, $product->refresh()->stock);
        $this->assertSame($admin->id, $sale->refresh()->cancelled_by);
        $this->get(route('sales.receipt', $sale))->assertSee('ANULADA');

        $page->call('cancel')->assertHasErrors('sale');
        $this->assertSame(10, $product->refresh()->stock);
    }

    public function test_a_seller_cannot_cancel_sales(): void
    {
        $product = $this->product(10);
        $sale = $this->sale($product, 4);

        Livewire::test('pages::sales.show', ['sale' => $sale])->assertDontSee('Anular')->call('cancel')->assertForbidden();

        $this->assertFalse($sale->refresh()->isCancelled());
        $this->assertSame(6, $product->refresh()->stock);
    }

    public function test_the_last_unit_is_sold_once(): void
    {
        $product = $this->product(1);
        $this->sale($product);

        $this->expectException(ValidationException::class);
        $this->sale($product);
    }

    public function test_sales_are_found_by_number_or_customer(): void
    {
        $product = $this->product();
        $first = $this->sale($product);
        $second = $this->sale($product);
        $second->customer()->associate(Customer::factory()->create(['name' => 'Beatriz Solano']))->save();

        $page = Livewire::test('pages::sales.index');
        $page->set('search', (string) $first->id)->assertSee(route('sales.show', $first))->assertDontSee(route('sales.show', $second));
        $page->set('search', 'solano')->assertSee(route('sales.show', $second))->assertDontSee(route('sales.show', $first));
    }

    public function test_the_warehouse_cannot_reach_any_sales_page(): void
    {
        $sale = $this->sale($this->product());
        $this->actingAs(User::factory()->create(['role' => Role::Warehouse]));

        foreach (['sales.index', 'sales.create', 'sales.show', 'sales.receipt', 'sales.pdf'] as $route) {
            $this->get(route($route, in_array($route, ['sales.show', 'sales.receipt', 'sales.pdf'], true) ? $sale : []))->assertForbidden();
        }
    }

    public function test_the_pdf_uses_the_configured_paper(): void
    {
        config(['sisventas.paper' => 'a4']);
        $sale = $this->sale($this->product());

        $response = $this->get(route('sales.pdf', $sale))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertStringContainsString('595.280 841.890', (string) $response->getContent());
    }
}
