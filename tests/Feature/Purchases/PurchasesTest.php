<?php

namespace Tests\Feature\Purchases;

use App\Actions\Purchases\CancelPurchase;
use App\Actions\Purchases\RegisterPurchase;
use App\Enums\Role;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PurchasesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['role' => Role::Warehouse]);
        $this->actingAs($this->user);
    }

    private function form(?Supplier $supplier = null): Testable
    {
        return Livewire::test('pages::purchases.create')
            ->set('supplier_id', (string) ($supplier ?? Supplier::factory()->create())->id);
    }

    private function purchase(Product $product, int $quantity): Purchase
    {
        return app(RegisterPurchase::class)->handle($this->user, [
            'supplier_id' => Supplier::factory()->create()->id,
            'receipt_type' => 'invoice',
            'receipt_number' => null,
            'purchased_on' => '2026-01-15',
            'tax_rate' => '0',
        ], [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => '5.00']]);
    }

    public function test_registering_a_purchase_adds_stock_and_stores_exact_totals(): void
    {
        [$coffee, $soap] = Product::factory()->count(2)->create();

        $this->form()
            ->set('receipt_number', ' F-001 ')
            ->set('tax_rate', '13')
            ->call('addProduct', $coffee->id)
            ->call('addProduct', $soap->id)
            ->set('items.0.quantity', '10')->set('items.0.unit_cost', '2.35')
            ->set('items.1.quantity', '3')->set('items.1.unit_cost', '0.10')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('purchases.show', Purchase::sole()));

        $purchase = Purchase::sole();
        $this->assertSame(['F-001', '23.80', '3.09', '26.89'], [$purchase->receipt_number, $purchase->subtotal, $purchase->tax, $purchase->total]);
        $this->assertTrue($purchase->user->is($this->user));
        $this->assertSame(2, $purchase->items()->count());
        $this->assertSame([10, 3], [$coffee->refresh()->stock, $soap->refresh()->stock]);

        $this->get(route('purchases.show', $purchase))->assertOk()->assertSee($coffee->name);
        $this->get(route('purchases.index'))->assertOk()->assertSee('Factura F-001');
    }

    public function test_scanning_the_same_code_adds_units_to_one_line(): void
    {
        $product = Product::factory()->create(['code' => 'ABC-1']);
        Product::factory()->create(['code' => 'ABC-12']);

        $this->form()
            ->set('productSearch', 'abc-1')->call('addFromSearch')
            ->set('productSearch', 'ABC-1')->call('addFromSearch')
            ->assertSet('items', [['product_id' => $product->id, 'quantity' => '2', 'unit_cost' => '']])
            ->assertSet('productSearch', '')
            ->set('productSearch', 'ABC')->call('addFromSearch')
            ->assertCount('items', 1);
    }

    public function test_incomplete_purchases_change_nothing(): void
    {
        $product = Product::factory()->create();

        $this->form()->call('save')->assertHasErrors('items');
        $this->form()->call('addProduct', $product->id)->call('save')->assertHasErrors('items.0.unit_cost');
        $this->form()->set('supplier_id', '')->call('save')->assertHasErrors('supplier_id');

        $this->assertSame(0, Purchase::count());
        $this->assertSame(0, $product->refresh()->stock);
    }

    #[TestWith(['items.0.quantity', '0'])]
    #[TestWith(['items.0.quantity', '1.5'])]
    #[TestWith(['items.0.quantity', '100001'])]
    #[TestWith(['items.0.unit_cost', '-1'])]
    #[TestWith(['items.0.unit_cost', '1e3'])]
    #[TestWith(['items.0.product_id', 999999])]
    #[TestWith(['tax_rate', '101'])]
    #[TestWith(['receipt_type', 'inventado'])]
    #[TestWith(['purchased_on', '2999-01-01'])]
    public function test_invalid_values_are_rejected(string $field, mixed $value): void
    {
        $product = Product::factory()->create();

        $this->form()->call('addProduct', $product->id)->set('items.0.unit_cost', '1')
            ->set($field, $value)->call('save')->assertHasErrors($field);

        $this->assertSame(0, Purchase::count());
    }

    public function test_inactive_products_and_suppliers_are_rejected(): void
    {
        $product = Product::factory()->create();
        $supplier = Supplier::factory()->create();
        $form = $this->form($supplier)->call('addProduct', $product->id)->set('items.0.unit_cost', '1');

        $product->is_active = false;
        $product->save();
        $supplier->is_active = false;
        $supplier->save();

        $form->call('save')->assertHasErrors(['supplier_id', 'items.0.product_id']);
    }

    public function test_a_receipt_cannot_be_registered_twice_unless_the_first_was_cancelled(): void
    {
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create();
        $register = fn (): Testable => $this->form($supplier)->set('receipt_number', 'F-9')
            ->call('addProduct', $product->id)->set('items.0.unit_cost', '1')->call('save');

        $register()->assertHasNoErrors();
        $register()->assertHasErrors('receipt_number');
        $this->assertSame(1, $product->refresh()->stock);

        app(CancelPurchase::class)->handle($this->user, Purchase::sole());
        $register()->assertHasNoErrors();
        $this->assertSame(1, $product->refresh()->stock);
    }

    public function test_cancelling_removes_the_stock_only_once(): void
    {
        $product = Product::factory()->create();
        $this->purchase($product, 4);
        $purchase = $this->purchase($product, 6);

        $page = Livewire::test('pages::purchases.show', ['purchase' => $purchase])->call('cancel')->assertHasNoErrors()->assertSee('Anulada');
        $this->assertSame(4, $product->refresh()->stock);
        $this->assertSame($this->user->id, $purchase->refresh()->cancelled_by);

        $page->call('cancel')->assertHasErrors('purchase');
        $this->assertSame(4, $product->refresh()->stock);
    }

    public function test_a_purchase_whose_units_are_gone_cannot_be_cancelled(): void
    {
        [$first, $second] = Product::factory()->count(2)->create();
        $purchase = app(RegisterPurchase::class)->handle($this->user, [
            'supplier_id' => Supplier::factory()->create()->id,
            'receipt_type' => 'invoice', 'receipt_number' => null, 'purchased_on' => '2026-01-15', 'tax_rate' => '0',
        ], [
            ['product_id' => $first->id, 'quantity' => 5, 'unit_cost' => '1.00'],
            ['product_id' => $second->id, 'quantity' => 5, 'unit_cost' => '1.00'],
        ]);
        $second->refresh()->decrement('stock', 1);

        Livewire::test('pages::purchases.show', ['purchase' => $purchase])
            ->call('cancel')->assertHasErrors('purchase')->assertSee('solo quedan 4');

        $this->assertFalse($purchase->refresh()->isCancelled());
        $this->assertSame([5, 4], [$first->refresh()->stock, $second->refresh()->stock]);
    }

    public function test_purchases_can_be_searched(): void
    {
        $product = Product::factory()->create();
        $one = $this->purchase($product, 1);
        $two = $this->purchase($product, 1);

        Livewire::test('pages::purchases.index')
            ->set('search', $one->supplier->name)
            ->assertSee(route('purchases.show', $one))->assertDontSee(route('purchases.show', $two));
    }

    public function test_sellers_cannot_reach_any_purchase_page(): void
    {
        $purchase = $this->purchase(Product::factory()->create(), 1);
        $this->actingAs(User::factory()->create());

        foreach ([route('purchases.index'), route('purchases.create'), route('purchases.show', $purchase)] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
