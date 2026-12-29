<?php

namespace Tests\Feature\Sales;

use App\Actions\Cash\OpenCash;
use App\Actions\Sales\CancelPayment;
use App\Actions\Sales\CancelSale;
use App\Actions\Sales\RegisterNote;
use App\Actions\Sales\RegisterPayment;
use App\Actions\Sales\RegisterSale;
use App\Enums\NoteOperation;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sisventas.tax_rate' => '0', 'sisventas.timezone' => 'America/Costa_Rica']);
        $this->admin = User::factory()->admin()->create();
        $this->seller = User::factory()->create(['role' => Role::Seller]);
        $this->customer = Customer::factory()->create(['name' => 'Beatriz Solano']);
        $this->actingAs($this->seller);
    }

    private function product(): Product
    {
        $product = Product::factory()->create(['price' => '100.00']);
        $product->stock = 10;
        $product->save();

        return $product;
    }

    private function form(): Testable
    {
        return Livewire::test('pages::sales.create')->call('addProduct', $this->product()->id);
    }

    /**
     * Venta de 100,00 a crédito.
     *
     * @param  numeric-string|null  $advance
     */
    private function credit(?string $advance = null, string $due = '2099-01-01'): Sale
    {
        return $this->sell($advance === null ? [] : [['method' => 'cash', 'detail' => null, 'amount' => $advance]], $due);
    }

    /**
     * @param  list<array{method: string, detail: string|null, amount: numeric-string|null, received?: numeric-string|null}>  $payments
     */
    private function sell(array $payments, ?string $due = null): Sale
    {
        return app(RegisterSale::class)->handle(
            $this->seller,
            ['customer_id' => $this->customer->id, 'receipt_type' => 'invoice', 'due_on' => $due, 'payments' => $payments],
            [['product_id' => $this->product()->id, 'quantity' => 1, 'unit_price' => '100.00', 'discount' => '0', 'tax_rate' => '0']],
        )->refresh();
    }

    public function test_a_sale_is_split_between_several_methods(): void
    {
        $this->form()
            ->set('payments.0.amount', '30.50')
            ->call('addPayment')->set('payments.1.method', 'card')->set('payments.1.detail', 'Voucher 77')
            ->assertSet('missing', '69.50')
            ->call('save')->assertHasNoErrors();

        $sale = Sale::sole();
        $this->assertSame([['cash', '30.50', '69.50'], ['card', '69.50', '0.00']], $sale->payments->map(fn (Payment $payment): array => [$payment->method, $payment->amount, $payment->balance])->all());
        $this->assertSame(['100.00', '0.00', false], [$sale->paid, $sale->due(), $sale->isCredit()]);

        $this->get(route('sales.receipt', $sale))->assertSee('Pago: Efectivo: ')->assertSee('Pago: Tarjeta (Voucher 77): ');
        $this->get(route('sales.pdf', $sale))->assertOk();
        $this->get(route('sales.show', $sale))->assertSee('Pagada')->assertDontSee('Registrar pago');
    }

    public function test_cash_sales_must_be_paid_exactly(): void
    {
        $form = $this->form();

        $form->set('payments.0.amount', '99.99')->call('save')->assertHasErrors('payments')->assertSee('Faltan 0.01 por pagar.');
        $form->set('payments.0.amount', '100.01')->call('save')->assertHasErrors('payments')->assertSee('Los pagos superan el total en 0.01.');
        $form->set('payments.0.amount', '')->call('addPayment')->call('save')->assertHasErrors('payments.1.amount');
        $form->set('payments.0.amount', '-5')->call('save')->assertHasErrors('payments.0.amount');
        $form->call('removePayment', 1)->call('removePayment', 0)->call('save')->assertHasErrors('payments');
        $form->set('payments', array_fill(0, 5, ['method' => 'cash', 'detail' => '', 'amount' => '20']))->call('save')->assertHasErrors('payments');

        $this->assertSame([0, 0], [Sale::count(), Payment::count()]);
    }

    public function test_a_free_sale_has_no_payment(): void
    {
        $this->form()->set('items.0.discount', '100')->call('save')->assertHasNoErrors();

        $this->assertSame([0, '0.00'], [Payment::count(), Sale::sole()->due()]);
    }

    public function test_a_credit_sale_needs_a_customer_and_a_valid_date(): void
    {
        $this->travelTo('2027-01-10 03:00:00'); // En Costa Rica aún es día 9.
        $form = $this->form()->set('condition', 'credit')->assertSet('payments', [])->assertSet('due_on', '2027-02-08');

        $form->call('save')->assertHasErrors('customer_id');
        $form->set('customer_id', (string) $this->customer->id);
        $form->set('due_on', '2027-01-08')->call('save')->assertHasErrors('due_on');
        $form->set('due_on', '')->call('save')->assertHasErrors('due_on');
        $form->set('due_on', '2027-01-09')->call('addPayment')->call('save')->assertHasErrors('payments.0.amount');
        $form->set('payments.0.amount', '100.01')->call('save')->assertHasErrors('payments');
        $form->set('payments.0.amount', '25')->call('save')->assertHasNoErrors();

        $sale = Sale::sole();
        $this->assertSame(['25.00', '75.00', false], [$sale->paid, $sale->due(), $sale->isOverdue()]);
        $this->get(route('sales.receipt', $sale))->assertSee('Crédito, vence el 09/01/2027');

        $this->travelTo('2027-01-10 07:00:00');
        $this->assertTrue($sale->isOverdue());
    }

    public function test_a_seller_registers_instalments_until_it_is_paid(): void
    {
        $sale = $this->credit();
        $page = Livewire::test('pages::sales.show', ['sale' => $sale])->assertSet('amount', '100.00')->assertSee('Pendiente');

        $page->set('amount', '100.01')->call('pay', false)->assertHasErrors('amount');
        $page->set('amount', '0')->call('pay', false)->assertHasErrors('amount');
        $page->set('method', 'other')->set('amount', '40')->call('pay', false)->assertHasErrors('detail');
        $page->set('detail', 'Vale')->call('pay', false)->assertHasNoErrors()->assertSet('amount', '60.00');
        $page->call('pay', true)->assertForbidden();

        $payment = Payment::sole();
        $this->get(route('payments.receipt', $payment))->assertOk()->assertSee('Beatriz Solano')->assertSee('Vale')->assertSee('Saldo pendiente');

        Livewire::test('pages::sales.show', ['sale' => $sale->refresh()])->call('pay', false)->assertHasNoErrors()->assertSee('Pagada')
            ->call('pay', false)->assertHasErrors('amount');
        $this->assertSame(['100.00', '0.00'], [$sale->refresh()->paid, $sale->due()]);

        // El documento conserva lo que se pagó al emitirlo.
        $this->assertSame([], $sale->document()->paymentLines());
        $this->assertTrue($sale->document()->isIntact());
    }

    public function test_cancelling_a_paid_sale_leaves_money_to_give_back(): void
    {
        $sale = $this->sell([['method' => 'card', 'detail' => null, 'amount' => null]]);
        app(CancelSale::class)->handle($this->admin, $sale);
        $this->assertSame('-100.00', $sale->due());

        Livewire::test('pages::sales.show', ['sale' => $sale])->assertSee('Un administrador debe registrar el reembolso.');

        $this->actingAs($this->admin);
        $page = Livewire::test('pages::sales.show', ['sale' => $sale])->assertSet('amount', '100.00')->assertSet('method', 'card');
        // Un cobro en una venta con dinero por devolver no tiene sentido.
        $page->call('pay', false)->assertHasErrors('amount');
        $page->call('pay', true)->assertHasNoErrors()->assertSee('Reembolso');

        $this->assertSame(['0.00', '0.00', '-100.00'], [$sale->refresh()->due(), $sale->paid, $sale->payments->last()?->amount]);
    }

    public function test_notes_change_what_is_owed(): void
    {
        $sale = $this->credit('80');
        $item = $sale->items()->sole()->id;
        $note = fn (NoteOperation $operation, string $amount) => app(RegisterNote::class)->handle($this->admin, $sale, $operation, 'Prueba', [$item => $amount]);

        $note(NoteOperation::Discount, '5');
        $this->assertSame('15.00', $sale->due());
        $note(NoteOperation::Discount, '25');
        $this->assertSame('-10.00', $sale->due());
        $note(NoteOperation::Charge, '12.50');
        $this->assertSame('2.50', $sale->due());

        app(CancelSale::class)->handle($this->admin, $sale);
        $this->assertSame('-80.00', $sale->due());
        $this->assertFalse($sale->isOverdue());
    }

    public function test_only_an_admin_cancels_a_payment_and_it_stops_counting(): void
    {
        $sale = $this->credit('30');
        $payment = $sale->payments()->sole();
        Livewire::test('pages::sales.show', ['sale' => $sale])->assertDontSee('Anular pago')->call('cancelPayment', $payment->id)->assertForbidden();

        $this->actingAs($this->admin);
        $page = Livewire::test('pages::sales.show', ['sale' => $sale])->call('cancelPayment', $payment->id)->assertHasNoErrors()->assertSee('Anulado');
        $this->assertSame(['0.00', '100.00', 1], [$sale->refresh()->paid, $sale->due(), Payment::count()]);
        $this->get(route('payments.receipt', $payment))->assertSee('ANULADO');

        $page->call('cancelPayment', $payment->id)->assertHasErrors('payment');
        $this->assertSame('0.00', $sale->refresh()->paid);
    }

    public function test_a_payment_already_given_back_cannot_be_cancelled(): void
    {
        $sale = $this->sell([['method' => 'cash', 'detail' => null, 'amount' => null]]);
        app(CancelSale::class)->handle($this->admin, $sale);
        app(RegisterPayment::class)->handle($this->admin, $sale, 'cash', null, '100', refund: true);

        $this->expectException(ValidationException::class);
        app(CancelPayment::class)->handle($this->admin, $sale->payments()->firstOrFail());
    }

    public function test_a_payment_of_another_sale_cannot_be_cancelled_from_here(): void
    {
        $other = $this->credit('10');
        $this->actingAs($this->admin);

        Livewire::test('pages::sales.show', ['sale' => $this->credit('20')])->call('cancelPayment', $other->payments()->sole()->id)->assertNotFound();
        $this->assertSame('10.00', $other->refresh()->paid);
    }

    public function test_the_receivables_page_adds_up_and_filters(): void
    {
        $pending = $this->credit('40');
        $overdue = $this->credit(due: '2020-01-01');
        $paid = $this->sell([['method' => 'cash', 'detail' => null, 'amount' => null]]);
        $refund = $this->sell([['method' => 'cash', 'detail' => null, 'amount' => null]]);
        app(CancelSale::class)->handle($this->admin, $refund);
        $link = fn (Sale $sale): string => route('sales.show', $sale).'"';

        $page = Livewire::test('pages::receivables.index')
            ->assertSet('summary', ['pending' => ['total' => '160.00', 'count' => 2], 'overdue' => ['total' => '100.00', 'count' => 1], 'refund' => ['total' => '100.00', 'count' => 1]])
            ->assertSee($link($pending), false)->assertSee($link($overdue), false)->assertDontSee($link($paid), false)->assertDontSee($link($refund), false);

        $page->set('status', 'overdue')->assertSee($link($overdue), false)->assertDontSee($link($pending), false);
        $page->set('status', 'refund')->assertSee($link($refund), false)->assertDontSee($link($pending), false);
        $page->set('status', 'pending')->set('search', 'nadie')->assertSee('Ninguna venta coincide')->assertSet('summary.pending.count', 0);
        $page->set('search', 'solano')->assertSet('summary.pending.total', '160.00');

        $this->get(route('sales.index'))->assertSee('Debe:')->assertSee('Por devolver:');
        $this->actingAs(User::factory()->create(['role' => Role::Warehouse]));
        $this->get(route('receivables.index'))->assertForbidden();
        $this->get(route('payments.receipt', $pending->payments()->sole()))->assertForbidden();
    }

    public function test_the_first_documents_still_show_their_payment(): void
    {
        $sale = $this->sell([['method' => 'cash', 'detail' => null, 'amount' => null]]);
        $content = $sale->document()->content;
        unset($content['payments'], $content['due_on']);
        $document = new Document([...$sale->document()->only('type', 'branch', 'terminal', 'number', 'currency', 'subtotal', 'tax', 'total', 'issued_at'), 'content' => [
            ...$content, 'payment' => ['method' => 'sinpe', 'label' => 'SINPE Móvil', 'detail' => '123'],
        ]]);

        $this->assertSame([['SINPE Móvil (123)'], null], [$document->paymentLines(), $document->dueDate()]);
    }

    public function test_the_migration_settles_past_sales(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('En MySQL los cambios de tablas no se deshacen al terminar la prueba.');
        }

        $cash = [['method' => 'card', 'detail' => 'V1', 'amount' => null]];
        [$normal, $cancelled, $adjusted, $old] = [$this->sell($cash), $this->sell($cash), $this->sell($cash), $this->sell($cash)];
        app(CancelSale::class)->handle($this->admin, $cancelled);
        app(RegisterNote::class)->handle($this->admin, $adjusted, NoteOperation::Discount, 'Prueba', [$adjusted->items()->sole()->id => '10']);

        $this->rollBackTo('2026_12_29_220000_create_payments_table');
        $this->assertSame(['card', 'V1'], array_values((array) DB::table('sales')->select('payment_method', 'payment_detail')->first()));
        DB::table('sales')->where('id', $old->id)->update(['payment_method' => null, 'payment_detail' => null]);
        Artisan::call('migrate');

        foreach ([[$normal, ['100.00']], [$cancelled, ['100.00', '-100.00']], [$adjusted, ['100.00', '-10.00']], [$old, []]] as [$sale, $amounts]) {
            $sale->refresh();
            $this->assertSame($amounts, $sale->payments->pluck('amount')->all());
            $this->assertSame('0.00', $sale->due());
        }

        $this->assertSame(0, Sale::whereRaw(Sale::DUE.' <> 0')->count());
    }

    public function test_a_sale_records_the_cash_received_and_its_change(): void
    {
        $cash = app(OpenCash::class)->handle($this->seller, '0');
        $form = $this->form()->call('addPayment')
            ->set('payments.0.method', 'card')->set('payments.0.amount', '30')
            ->set('payments.1.received', '50')->assertSee('Faltan: ')
            ->call('save')->assertHasErrors('payments.1.received')->assertSee('No alcanza: faltan 20.00.');
        $this->assertSame(0, Sale::count());

        $form->set('payments.1.received', '100.50')->assertSee('Vuelto: ')->call('save')->assertHasNoErrors();

        $sale = Sale::sole();
        [$card, $paid] = $sale->payments->all();
        $this->assertSame([null, null], [$card->received, $card->change()]);
        $this->assertSame(['70.00', '100.50', '30.50'], [$paid->amount, $paid->received, $paid->change()]);
        // En la caja se queda lo cobrado, no el billete.
        $this->assertSame('70.00', $cash->refresh()->expected()['cash']);
        $this->assertSame([['received' => '100.50', 'change' => '30.50']], $sale->document()->changeLines());
        $this->assertTrue($sale->document()->isIntact());
        $this->get(route('sales.receipt', $sale))->assertOk()->assertSee('Recibido en efectivo');
        $this->get(route('payments.receipt', $paid))->assertOk()->assertSee('Vuelto');
        $this->get(route('payments.receipt', $card))->assertOk()->assertDontSee('Vuelto');
        $this->get(route('sales.show', $sale))->assertOk()->assertSee(', vuelto ');
    }

    public function test_changing_the_method_forgets_the_cash_received(): void
    {
        $this->form()->set('payments.0.received', '5')->set('payments.0.method', 'card')->assertSet('payments.0.received', '')
            ->call('save')->assertHasNoErrors();

        $this->assertNull(Payment::sole()->received);
        // Aunque llegue por otra vía, solo se guarda en efectivo.
        $sale = $this->sell([['method' => 'card', 'detail' => null, 'amount' => null, 'received' => '500']]);
        $this->assertNull($sale->payments()->sole()->received);
        $this->assertSame([], $sale->document()->changeLines());
    }

    public function test_an_instalment_gives_change(): void
    {
        $sale = $this->credit();
        $page = Livewire::test('pages::sales.show', ['sale' => $sale])->set('method', 'cash')->set('amount', '40');

        $page->set('received', '30')->call('pay', false)->assertHasErrors('received');
        $page->set('received', 'mil')->call('pay', false)->assertHasErrors('received');
        $page->set('received', '50')->assertSee('Vuelto: ')->call('pay', false)->assertHasNoErrors()->assertSet('received', '');

        $payment = $sale->payments()->sole();
        $this->assertSame(['40.00', '50.00', '10.00', '60.00'], [$payment->amount, $payment->received, $payment->change(), $sale->refresh()->due()]);
    }

    public function test_a_refund_has_no_change(): void
    {
        $sale = $this->sell([['method' => 'cash', 'detail' => null, 'amount' => null]]);
        app(CancelSale::class)->handle($this->admin, $sale);

        $refund = app(RegisterPayment::class)->handle($this->admin, $sale->refresh(), 'cash', null, '100', refund: true, received: '1');

        $this->assertNull($refund->received);
    }
}
