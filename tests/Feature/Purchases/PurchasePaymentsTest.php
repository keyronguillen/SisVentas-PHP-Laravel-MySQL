<?php

namespace Tests\Feature\Purchases;

use App\Actions\Cash\CloseCash;
use App\Actions\Cash\OpenCash;
use App\Actions\Purchases\CancelPurchase;
use App\Actions\Purchases\CancelPurchasePayment;
use App\Actions\Purchases\RegisterPurchase;
use App\Actions\Purchases\RegisterPurchasePayment;
use App\Enums\Role;
use App\Models\CashSession;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PurchasePaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sisventas.tax_rate' => '0', 'sisventas.timezone' => 'America/Costa_Rica']);
        $this->admin = User::factory()->admin()->create();
        $this->warehouse = User::factory()->create(['role' => Role::Warehouse]);
        $this->actingAs($this->admin);
    }

    /**
     * Compra de 100,00 a crédito.
     */
    private function credit(string $due = '2099-01-01', ?Supplier $supplier = null): Purchase
    {
        return $this->buy($due, null, $supplier);
    }

    /**
     * @param  array{method: string, detail: string|null, amount: numeric-string|null, from_cash?: bool}|null  $payment
     */
    private function buy(?string $due, ?array $payment, ?Supplier $supplier = null, ?Product $product = null): Purchase
    {
        return app(RegisterPurchase::class)->handle($this->admin, [
            'supplier_id' => ($supplier ?? Supplier::factory()->create())->id,
            'receipt_type' => 'invoice', 'receipt_number' => null, 'purchased_on' => '2026-01-15', 'tax_rate' => '0',
            'due_on' => $due, 'payment' => $payment,
        ], [['product_id' => ($product ?? Product::factory()->create())->id, 'quantity' => 10, 'unit_cost' => '10.00']])->refresh();
    }

    private function form(): Testable
    {
        return Livewire::test('pages::purchases.create')
            ->set('supplier_id', (string) Supplier::factory()->create()->id)
            ->call('addProduct', Product::factory()->create()->id)
            ->set('items.0.quantity', '10')->set('items.0.unit_cost', '10');
    }

    /**
     * @param  callable(): mixed  $action
     */
    private function assertFails(string $key, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($key, $exception->errors());

            return;
        }

        $this->fail('Debía rechazarse.');
    }

    public function test_a_cash_purchase_records_how_it_was_paid(): void
    {
        $this->form()->set('method', 'transfer')->set('detail', ' SINPE 88 ')->call('save')->assertHasNoErrors();

        $payment = PurchasePayment::sole();
        $this->assertSame(['transfer', 'SINPE 88', '100.00', null], [$payment->method, $payment->detail, $payment->amount, $payment->cash_movement_id]);
        $this->assertSame(['100.00', '0.00', false], [$payment->purchase->paid, $payment->purchase->due(), $payment->purchase->isCredit()]);
        $this->get(route('purchases.show', $payment->purchase))->assertOk()->assertSee('Contado')->assertSee('Pagada');
    }

    public function test_a_credit_purchase_keeps_its_debt_and_advance(): void
    {
        $this->form()->set('condition', 'credit')->assertNotSet('due_on', '')
            ->set('due_on', now()->addYear()->toDateString())->set('amount', '100.01')->call('save')->assertHasErrors('amount')
            ->set('amount', '25.50')->call('save')->assertHasNoErrors();
        $this->form()->set('condition', 'credit')->set('due_on', now()->addYear()->toDateString())->call('save')->assertHasNoErrors();

        $this->assertSame(['74.50', '100.00'], Purchase::query()->orderBy('id')->get()->map->due()->all());
        $this->assertSame(1, PurchasePayment::count());
        $this->get(route('purchases.index'))->assertOk()->assertSee('Debes: ');
    }

    public function test_invalid_credit_data_is_rejected(): void
    {
        $form = $this->form()->set('condition', 'credit');

        $form->set('purchased_on', '2026-02-10')->set('due_on', '2026-02-09')->call('save')->assertHasErrors('due_on');
        $form->set('due_on', '')->call('save')->assertHasErrors('due_on');
        $form->set('due_on', '2026-02-10')->set('amount', '-5')->call('save')->assertHasErrors('amount');
        $form->set('amount', '5')->set('method', 'other')->call('save')->assertHasErrors('detail');
        $form->set('method', 'inventado')->call('save')->assertHasErrors('method');
        $this->assertSame([0, 0], [Purchase::count(), (int) Product::sum('stock')]);
    }

    public function test_instalments_never_exceed_the_debt(): void
    {
        $purchase = $this->credit();
        $page = Livewire::test('pages::purchases.show', ['purchase' => $purchase])->assertSet('amount', '100.00');

        $page->set('amount', '60')->call('pay', false)->assertHasNoErrors()->assertSet('amount', '40.00');
        $page->set('amount', '40.01')->call('pay', false)->assertHasErrors('amount');
        $page->set('amount', '40')->call('pay', false)->assertHasNoErrors()->assertSee('Pagada');
        $page->set('amount', '1')->call('pay', false)->assertHasErrors('amount');
        $page->set('amount', '1')->call('pay', true)->assertHasErrors('amount');

        $this->assertSame(['100.00', 2], [$purchase->refresh()->paid, $purchase->payments()->count()]);
    }

    public function test_cancelling_a_paid_purchase_leaves_money_to_recover(): void
    {
        $purchase = $this->buy(null, ['method' => 'transfer', 'detail' => null, 'amount' => null]);
        app(CancelPurchase::class)->handle($this->admin, $purchase);
        $this->assertSame('-100.00', $purchase->due());
        $this->get(route('payables.index', ['ver' => 'refund']))->assertOk()->assertSee(route('purchases.show', $purchase));

        $page = Livewire::test('pages::purchases.show', ['purchase' => $purchase])->assertSee('Por recuperar');
        $page->set('amount', '100')->call('pay', true)->assertHasNoErrors()->assertSee('Devolución');
        $this->assertSame('0.00', $purchase->refresh()->due());

        [$payment, $refund] = $purchase->payments->all();
        $page->call('cancelPayment', $payment->id)->assertHasErrors('payment');
        $page->call('cancelPayment', $refund->id)->assertHasNoErrors()->call('cancelPayment', $payment->id)->assertHasNoErrors();
        $this->assertSame('0.00', $purchase->refresh()->paid);
    }

    public function test_an_unpaid_or_unrecorded_purchase_leaves_nothing_to_recover(): void
    {
        foreach ([$this->credit(), $this->buy(null, null)] as $purchase) {
            app(CancelPurchase::class)->handle($this->admin, $purchase);
            $this->assertSame('0.00', $purchase->due());
        }
    }

    public function test_a_cancelled_payment_becomes_debt_again(): void
    {
        $purchase = $this->credit();
        $payment = app(RegisterPurchasePayment::class)->handle($this->admin, $purchase, 'transfer', null, '30');

        app(CancelPurchasePayment::class)->handle($this->admin, $payment);

        $this->assertSame('100.00', $purchase->refresh()->due());
        $this->assertFails('payment', fn () => app(CancelPurchasePayment::class)->handle($this->admin, $payment));
        // Otra compra no puede anular este pago.
        Livewire::test('pages::purchases.show', ['purchase' => $this->credit()])->call('cancelPayment', $payment->id)->assertNotFound();
    }

    public function test_cash_payments_can_leave_the_register(): void
    {
        $session = app(OpenCash::class)->handle($this->admin, '150');
        $this->form()->set('from_cash', true)->call('save')->assertHasNoErrors();
        $this->assertSame('50.00', $session->refresh()->expected()['cash']);
        $this->get(route('cash.index'))->assertSee('Compra n.º '.Purchase::sole()->id.': pago a');

        // No alcanza: no se guarda ni la compra ni su stock.
        $this->form()->set('from_cash', true)->call('save')->assertHasErrors('amount')->assertSee('solo debería haber 50.00');
        $this->assertSame([1, 10], [Purchase::count(), (int) Product::sum('stock')]);

        // Con otra forma de pago, la caja no se toca.
        $purchase = $this->credit();
        app(RegisterPurchasePayment::class)->handle($this->admin, $purchase, 'transfer', null, '10', fromCash: true);
        $this->assertSame('50.00', $session->refresh()->expected()['cash']);

        $payment = app(RegisterPurchasePayment::class)->handle($this->admin, $purchase, 'cash', null, '20', fromCash: true);
        app(CancelPurchasePayment::class)->handle($this->admin, $payment);
        $this->assertSame('50.00', $session->refresh()->expected()['cash']);
        $this->assertSame(['-100.00', '-20.00', '20.00'], $session->movements->pluck('amount')->all());
    }

    public function test_a_closed_register_never_changes(): void
    {
        $session = app(OpenCash::class)->handle($this->admin, '100');
        $purchase = $this->credit();
        $payment = app(RegisterPurchasePayment::class)->handle($this->admin, $purchase, 'cash', null, '20', fromCash: true);
        app(CloseCash::class)->handle($this->admin, $session, ['cash' => '80'], null);
        $next = app(OpenCash::class)->handle($this->admin, '80');

        app(CancelPurchasePayment::class)->handle($this->admin, $payment);

        $this->assertSame([1, 0], [$session->movements()->count(), $next->movements()->count()]);
        app(CloseCash::class)->handle($this->admin, $next, ['cash' => '80'], null);
        $this->assertFails('cash', fn () => app(RegisterPurchasePayment::class)->handle($this->admin, $purchase, 'cash', null, '1', fromCash: true));
        $this->assertSame('0.00', $purchase->refresh()->paid);
    }

    public function test_payables_add_up_by_supplier_and_state(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Distribuidora Norte']);
        $late = $this->credit('2026-02-01', $supplier);
        $soon = $this->credit('2099-01-01');
        app(RegisterPurchasePayment::class)->handle($this->admin, $soon, 'transfer', null, '40');
        $paid = $this->buy(null, null);

        $page = Livewire::test('pages::payables.index')
            ->assertSee(route('purchases.show', $late))->assertSee(route('purchases.show', $soon))->assertDontSee(route('purchases.show', $paid));
        $this->assertSame(['160.00', '100.00', '0.00'], array_column($page->get('summary'), 'total'));

        $page->set('status', 'overdue')->assertSee(route('purchases.show', $late))->assertDontSee(route('purchases.show', $soon));
        $page->set('status', 'pending')->set('search', 'norte')->assertDontSee(route('purchases.show', $soon));
        $this->assertSame(['100.00', '100.00', '0.00'], array_column($page->get('summary'), 'total'));
    }

    public function test_the_warehouse_pays_but_never_touches_the_register(): void
    {
        app(OpenCash::class)->handle($this->admin, '500');
        $purchase = $this->credit();
        $this->actingAs($this->warehouse);

        $page = Livewire::test('pages::purchases.show', ['purchase' => $purchase])->assertDontSee('Sale de la caja');
        $page->set('amount', '10')->call('pay', false)->assertHasNoErrors();
        $page->set('amount', '10')->set('from_cash', true)->call('pay', false)->assertForbidden();
        $this->form()->set('from_cash', true)->call('save')->assertForbidden();
        $this->assertSame(['10.00', 0], [$purchase->refresh()->paid, DB::table('cash_movements')->count()]);

        $this->actingAs(User::factory()->create(['role' => Role::Seller]))->get(route('payables.index'))->assertForbidden();
    }

    public function test_deleting_examples_keeps_registers_with_real_payments(): void
    {
        $example = Product::factory()->create();
        DB::table('demo_records')->insert(['table_name' => 'products', 'record_id' => $example->id]);
        $cash = ['method' => 'cash', 'detail' => null, 'amount' => null, 'from_cash' => true];
        $sessions = [];

        foreach ([[$example], [$example, null]] as $products) {
            $sessions[] = $session = app(OpenCash::class)->handle($this->admin, '500');

            foreach ($products as $product) {
                $this->buy(null, $cash, product: $product);
            }

            app(CloseCash::class)->handle($this->admin, $session, ['cash' => bcsub('500', (string) (100 * count($products)), 2)], null);
        }

        $this->artisan('demo:borrar --si')->assertSuccessful();

        $this->assertSame([$sessions[1]->id], CashSession::query()->pluck('id')->all());
        $this->assertSame([1, 1], [Purchase::count(), PurchasePayment::whereNotNull('cash_movement_id')->count()]);
    }

    public function test_the_migration_settles_past_purchases(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('En MySQL, deshacer una migración rompe la transacción de la prueba.');
        }

        $normal = $this->credit();
        $cancelled = $this->credit();
        app(CancelPurchase::class)->handle($this->admin, $cancelled);

        $this->rollBackTo('2026_12_29_250000_create_purchase_payments_table');
        Artisan::call('migrate');

        $this->assertSame(['0.00', '100.00', '0.00'], [$normal->refresh()->due(), $normal->total, $cancelled->refresh()->due()]);
        $this->assertNull($normal->due_on);
    }
}
