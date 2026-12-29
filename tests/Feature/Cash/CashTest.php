<?php

namespace Tests\Feature\Cash;

use App\Actions\Cash\CloseCash;
use App\Actions\Cash\OpenCash;
use App\Actions\Cash\RegisterCashMovement;
use App\Actions\Sales\CancelPayment;
use App\Actions\Sales\CancelSale;
use App\Actions\Sales\RegisterPayment;
use App\Actions\Sales\RegisterSale;
use App\Enums\Role;
use App\Models\CashCount;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CashTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sisventas.tax_rate' => '0']);
        $this->seller = User::factory()->create(['role' => Role::Seller]);
        $this->actingAs($this->seller);
    }

    /**
     * Venta de 100,00.
     *
     * @param  array<string, numeric-string>  $payments  Importe de cada forma de pago.
     */
    private function sell(array $payments, ?string $due = null): Sale
    {
        $product = Product::factory()->create(['price' => '100.00']);
        $product->stock = 1;
        $product->save();

        return app(RegisterSale::class)->handle(
            $this->seller,
            [
                'customer_id' => Customer::factory()->create()->id,
                'receipt_type' => 'ticket',
                'due_on' => $due,
                'payments' => array_map(fn (string $method, string $amount): array => ['method' => $method, 'detail' => null, 'amount' => $amount], array_keys($payments), array_values($payments)),
            ],
            [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => '100.00', 'discount' => '0', 'tax_rate' => '0']],
        )->refresh();
    }

    /**
     * @param  numeric-string  $amount
     */
    private function open(string $amount = '50.00'): CashSession
    {
        return app(OpenCash::class)->handle($this->seller, $amount)->refresh();
    }

    public function test_a_whole_shift_from_opening_to_closing(): void
    {
        $before = $this->sell(['cash' => '100']);
        Livewire::test('pages::cash.index')->set('opening_amount', '50.25')->call('open')->assertHasNoErrors()->assertSee('Cerrar caja');
        $session = CashSession::sole();

        $this->sell(['cash' => '30', 'card' => '70']);
        $credit = $this->sell(['cash' => '10'], '2099-01-01');
        app(RegisterPayment::class)->handle($this->seller, $credit, 'cash', null, '20');
        $cancelled = $this->sell(['card' => '100']);
        app(CancelSale::class)->handle($this->seller, $cancelled);
        app(RegisterPayment::class)->handle($this->seller, $cancelled, 'cash', null, '40', refund: true);

        $page = Livewire::test('pages::cash.index');
        $page->set('direction', 'out')->set('amount', '15')->set('reason', 'Bolsas')->call('move')->assertHasNoErrors()->assertSee('Bolsas');
        $page->set('direction', 'in')->set('amount', '5')->set('reason', 'Monedas')->call('move')->assertHasNoErrors();

        // 50,25 + 30 + 10 + 20 − 40 − 15 + 5.
        $this->assertSame(['cash' => '60.25', 'card' => '170.00'], $session->refresh()->expected());
        $this->assertNull($before->payments()->sole()->cash_session_id);

        $page->set('counted.cash', '60')->call('close')->assertHasErrors('counted.card');
        $page->set('counted.card', '170')->call('close')->assertHasErrors('note');
        $this->assertSame([0, true], [CashCount::count(), $session->refresh()->isOpen()]);
        $page->set('note', 'Faltó una moneda')->call('close')->assertHasNoErrors()->assertRedirect(route('cash.show', $session));

        $session->refresh();
        $this->assertSame(['-0.25', false, false, $this->seller->id], [$session->difference(), $session->isBalanced(), $session->isOpen(), $session->closed_by]);
        $this->get(route('cash.show', $session))->assertOk()->assertSee('Falta ')->assertSee('Faltó una moneda')->assertSee('Bolsas')->assertSee('Reembolso');
        $this->get(route('cash.receipt', $session))->assertOk()->assertSee('Cierre de caja n.º '.$session->id)->assertSee('Faltó una moneda');
        // El siguiente turno propone el mismo fondo.
        Livewire::test('pages::cash.index')->assertSet('opening_amount', '50.25')->assertSee('Abrir caja');
    }

    public function test_only_one_cash_is_open_per_place(): void
    {
        $this->open();
        Livewire::test('pages::cash.index')->set('opening_amount', '1')->call('open')->assertHasErrors('cash');

        config(['sisventas.terminal' => '2']);
        $second = $this->open();
        $sale = $this->sell(['cash' => '100']);

        $this->assertSame([2, $second->id], [CashSession::count(), $sale->payments()->sole()->cash_session_id]);
    }

    public function test_a_closed_cash_never_changes(): void
    {
        $session = $this->open();
        $sale = $this->sell(['cash' => '100']);
        app(CloseCash::class)->handle($this->seller, $session, ['cash' => '150'], null);

        // Un pago anulado después no altera el arqueo, y uno nuevo ya no entra.
        app(CancelPayment::class)->handle(User::factory()->admin()->create(), $sale->payments()->sole());
        app(RegisterPayment::class)->handle($this->seller, $sale->refresh(), 'cash', null, '100');
        $session->refresh();
        $this->assertSame([['cash' => '150.00'], true, 1], [$session->expected(), $session->isBalanced(), $session->payments()->count()]);
        $this->travel(1)->minutes();
        $this->get(route('cash.index'))->assertOk();

        foreach ([
            fn () => app(CloseCash::class)->handle($this->seller, $session, ['cash' => '1'], 'Otra vez'),
            fn () => app(RegisterCashMovement::class)->handle($this->seller, '1', 'Tarde', false),
        ] as $change) {
            try {
                $change();
                $this->fail('La caja cerrada cambió.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('cash', $exception->errors());
            }
        }
    }

    public function test_a_payment_cancelled_during_the_shift_stops_counting(): void
    {
        $session = $this->open('0');
        $sale = $this->sell(['cash' => '100']);
        app(CancelPayment::class)->handle(User::factory()->admin()->create(), $sale->payments()->sole());

        $this->assertSame(['cash' => '0.00'], $session->refresh()->expected());
    }

    public function test_differences_that_cancel_out_still_need_an_explanation(): void
    {
        $session = $this->open('0');
        $this->sell(['cash' => '50', 'card' => '50']);
        $page = Livewire::test('pages::cash.index')->set('counted', ['cash' => '60', 'card' => '40']);

        $page->call('close')->assertHasErrors('note')->set('note', 'Se anotó al revés')->call('close')->assertHasNoErrors();
        $this->assertSame('0.00', $session->refresh()->difference());
        $this->get(route('cash.index'))->assertSee('Diferencias que se compensan');
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        Livewire::test('pages::cash.index')->set('opening_amount', '-1')->call('open')->assertHasErrors('opening_amount');
        $this->open('10');
        $page = Livewire::test('pages::cash.index')->set('reason', 'Prueba');

        $page->set('amount', '10.01')->call('move')->assertHasErrors('amount')->assertSee('solo debería haber 10.00');
        $page->set('amount', '0')->call('move')->assertHasErrors('amount');
        $page->set('amount', '1')->set('reason', ' ')->call('move')->assertHasErrors('reason');
        $page->set('counted.cash', '-1')->call('close')->assertHasErrors('counted.cash');
        $page->set('counted.cash', 'diez')->call('close')->assertHasErrors('counted.cash');
        $this->assertTrue(CashSession::sole()->isOpen());
    }

    public function test_sales_warn_when_the_cash_is_closed(): void
    {
        $this->get(route('sales.create'))->assertSee('La caja está cerrada');
        $session = $this->open();
        $this->get(route('sales.create'))->assertDontSee('La caja está cerrada');

        app(CloseCash::class)->handle($this->seller, $session, ['cash' => '50'], null);
        $this->travel(1)->minutes();
        $this->sell(['cash' => '100']);
        $this->get(route('cash.index'))->assertSee('Hay 1 pago anotado con la caja cerrada');
    }

    public function test_an_open_cash_from_another_day_is_flagged(): void
    {
        $session = $this->open();
        $this->get(route('cash.index'))->assertDontSee('se abrió otro día');
        $this->get(route('cash.show', $session))->assertRedirect(route('cash.index'));
        $this->travel(1)->days();
        $this->get(route('cash.index'))->assertSee('se abrió otro día');
    }

    public function test_the_warehouse_cannot_reach_the_cash(): void
    {
        $session = $this->open();
        $this->actingAs(User::factory()->create(['role' => Role::Warehouse]));

        $this->get(route('cash.index'))->assertForbidden();
        $this->get(route('cash.show', $session))->assertForbidden();
        $this->get(route('cash.receipt', $session))->assertForbidden();
    }

    public function test_deleting_examples_removes_only_practice_shifts(): void
    {
        User::factory()->admin()->create();
        $practice = $this->open();
        $sale = $this->sell(['cash' => '100']);
        DB::table('demo_records')->insert(['table_name' => 'products', 'record_id' => $sale->items()->sole()->product_id]);
        app(CloseCash::class)->handle($this->seller, $practice, ['cash' => '150'], null);
        $mixed = $this->open();
        $other = $this->sell(['cash' => '100']);
        DB::table('demo_records')->insert(['table_name' => 'products', 'record_id' => $other->items()->sole()->product_id]);
        $this->sell(['cash' => '100']);
        app(CloseCash::class)->handle($this->seller, $mixed, ['cash' => '250'], null);
        $empty = $this->open();

        $this->artisan('demo:borrar --si')->assertSuccessful();

        $this->assertSame([$mixed->id, $empty->id], CashSession::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame([1, 1], [Sale::count(), CashCount::count()]);
    }
}
