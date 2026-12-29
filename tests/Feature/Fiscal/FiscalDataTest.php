<?php

namespace Tests\Feature\Fiscal;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FiscalDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sisventas.country' => 'CR', 'sisventas.tax_rate' => '13']);
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(string $price, array $attributes = []): Product
    {
        $product = Product::factory()->create(['price' => $price, ...$attributes]);
        $product->stock = 100;
        $product->save();

        return $product;
    }

    private function sell(Product ...$products): Testable
    {
        $form = Livewire::test('pages::sales.create');

        foreach ($products as $product) {
            $form->call('addProduct', $product->id);
        }

        return $form->call('save');
    }

    public function test_each_line_keeps_its_own_tax(): void
    {
        $this->sell(
            $this->product('10.00'),
            $this->product('10.05', ['tax_rate' => '1.00', 'tax_code' => '02']),
            $this->product('5.00', ['tax_rate' => '0.00', 'tax_code' => '10']),
            $this->product('0.35'),
        )->assertHasNoErrors();

        $sale = Sale::sole();
        // 1,30 + 0,10 + 0 + 0,05 (0,0455): cada línea se redondea por separado.
        $this->assertSame(['25.40', '1.45', '26.85'], [$sale->subtotal, $sale->tax, $sale->total]);
        $this->assertSame(['08', '02', '10', '08'], $sale->items->pluck('tax_code')->all());
        $this->assertSame([
            ['rate' => '13.00', 'tax' => '1.35'], ['rate' => '1.00', 'tax' => '0.10'], ['rate' => '0.00', 'tax' => '0.00'],
        ], $sale->document()->taxes());

        foreach (['sales.show', 'sales.receipt'] as $route) {
            $this->get(route($route, $sale))->assertOk()->assertSee('Impuesto (13 %)')->assertSee('Impuesto (1 %)');
        }

        $this->get(route('sales.pdf', $sale))->assertOk();
    }

    public function test_later_tax_changes_do_not_alter_past_sales(): void
    {
        $product = $this->product('100.00');
        $this->sell($product);
        $product->update(['tax_rate' => '4.00', 'tax_code' => '04']);

        $this->assertSame([['rate' => '13.00', 'tax' => '13.00']], Sale::sole()->document()->taxes());
    }

    public function test_the_seller_cannot_change_the_tax(): void
    {
        $form = Livewire::test('pages::sales.create')->call('addProduct', $this->product('100.00')->id);

        $form->set('items.0.tax_rate', '0')->call('save')->assertHasErrors('items.0.unit_price')->assertSet('items.0.tax_rate', '13');
        $this->assertSame(0, Sale::count());
    }

    public function test_receipts_are_numbered_by_type_and_place_without_gaps(): void
    {
        $product = $this->product('1.00');
        $this->sell($product);
        $this->sell($product);
        // Una venta rechazada no gasta número.
        Livewire::test('pages::sales.create')->call('addProduct', $product->id)->set('items.0.quantity', '500')->call('save')->assertHasErrors();
        $this->sell($product);
        Livewire::test('pages::sales.create')->set('receipt_type', 'ticket')->call('addProduct', $product->id)->call('save');
        config(['sisventas.branch' => '2', 'sisventas.terminal' => '30']);
        $this->sell($product);

        $this->assertSame([
            'Factura 001-00001-0000000001', 'Factura 001-00001-0000000002', 'Factura 001-00001-0000000003',
            'Tiquete 001-00001-0000000001', 'Factura 002-00030-0000000001',
        ], Sale::query()->orderBy('id')->get()->map(fn (Sale $sale): string => $sale->document()->label())->all());

        $last = Sale::query()->latest('id')->firstOrFail();
        Livewire::test('pages::sales.index')->set('search', '002-00030-0000000001')
            ->assertSee(route('sales.show', $last))->assertDontSee(route('sales.show', $last->id - 1).'"', false);
    }

    public function test_the_payment_is_stored_and_other_needs_a_detail(): void
    {
        $form = Livewire::test('pages::sales.create')->call('addProduct', $this->product('1.00')->id);

        $form->set('payments.0.method', 'other')->call('save')->assertHasErrors('payments.0.detail');
        $form->set('payments.0.method', 'sinpe')->set('payments.0.detail', ' 12345 ')->call('save')->assertHasNoErrors();

        $sale = Sale::sole();
        $payment = $sale->payments()->sole();
        $this->assertSame(['sinpe', '12345', $sale->total, '0.00'], [$payment->method, $payment->detail, $payment->amount, $sale->due()]);

        // Aunque después se cambie de país, el nombre se conserva.
        config(['sisventas.country' => '']);
        $this->get(route('sales.receipt', $sale))->assertSee('Pago: SINPE Móvil (12345)');
    }

    public function test_products_save_their_fiscal_data(): void
    {
        $product = $this->product('10.00');
        $page = Livewire::test('pages::products.index')->call('edit', $product->id)->assertSet('tax', '')->assertSee('Código CABYS');

        $page->set('fiscal_code', '123')->call('save')->assertHasErrors('fiscal_code');
        $page->set('tax', '07')->call('save')->assertHasErrors('tax');
        $page->set('fiscal_code', '2399999000000')->set('tax', '09')->set('unit', 'kg')->call('save')->assertHasNoErrors();

        $product->refresh();
        $this->assertSame(['2399999000000', '0.50', '09', 'kg'], [$product->fiscal_code, $product->tax_rate, $product->tax_code, $product->unit]);

        $page->call('edit', $product->id)->assertSet('tax', '09')->set('tax', '')->call('save')->assertHasNoErrors();
        $this->assertSame([null, null], [$product->refresh()->tax_rate, $product->tax_code]);
    }

    public function test_a_rate_without_a_national_code_must_be_chosen_again(): void
    {
        $product = $this->product('10.00', ['tax_rate' => '0.00']);

        Livewire::test('pages::products.index')->call('edit', $product->id)->assertSet('tax', '?')
            ->call('save')->assertHasErrors('tax')
            ->set('tax', '10')->call('save')->assertHasNoErrors();
        $this->assertSame('10', $product->refresh()->tax_code);
    }

    public function test_other_countries_write_the_rate_and_any_code(): void
    {
        config(['sisventas.country' => '']);
        $product = $this->product('10.00');

        Livewire::test('pages::products.index')->call('edit', $product->id)
            ->set('tax', '18.5')->set('fiscal_code', 'ABC-1')->call('save')->assertHasNoErrors();
        $this->assertSame(['18.50', null, 'ABC-1'], [$product->refresh()->tax_rate, $product->tax_code, $product->fiscal_code]);

        $this->sell($product)->assertHasNoErrors();
        $this->assertSame('11.85', Sale::sole()->total);
    }

    #[TestWith(['identity', '1-0234-0567', '102340567'])]
    #[TestWith(['tax_id', '3-101-a00001', '3101A00001'])]
    #[TestWith(['dimex', '155812345678', '155812345678'])]
    #[TestWith(['identity', '012345678', null])]
    #[TestWith(['tax_id', '310112345', null])]
    #[TestWith(['nite', '123', null])]
    public function test_customer_documents_follow_the_country(string $type, string $number, ?string $stored): void
    {
        $form = Livewire::test('pages::contacts.index', ['contactType' => 'customer'])
            ->call('create')->set('name', 'Ana')->set('document_type', $type)->set('document_number', $number)->call('save');

        $stored === null ? $form->assertHasErrors('document_number') : $form->assertHasNoErrors();
        $this->assertSame($stored, Customer::query()->value('document_number'));
    }

    public function test_an_old_document_does_not_block_other_changes(): void
    {
        $customer = Customer::factory()->create(['document_type' => 'identity', 'document_number' => 'EJEMPLO-001']);
        $page = Livewire::test('pages::contacts.index', ['contactType' => 'customer']);

        $page->call('edit', $customer->id)->set('phone', '22223333')->set('economic_activity', '4711.0')->call('save')->assertHasNoErrors();
        $this->assertSame(['22223333', '4711.0'], [$customer->refresh()->phone, $customer->economic_activity]);

        $page->call('edit', $customer->id)->set('document_number', 'EJEMPLO-002')->call('save')->assertHasErrors('document_number');
    }

    public function test_the_issuer_is_validated_by_the_chosen_country_and_printed(): void
    {
        config(['sisventas.country' => '']);
        $this->product('1.00');
        $page = Livewire::test('pages::business.edit')->assertDontSee('Datos pendientes')
            ->set('country', 'CR')->set('legal_name', 'Comercial Ñandú S.A.')
            ->set('document_type', 'tax_id')->set('document_number', '3-101-12')
            ->set('postal_code', '80101')->set('economic_activity', '47')->set('branch', '0')
            ->call('save')->assertHasErrors(['document_number', 'postal_code', 'economic_activity', 'branch']);

        $page->set('document_number', '3-101-123456')->set('postal_code', '10101')->set('economic_activity', '4711.0')->set('branch', '1')
            ->call('save')->assertHasNoErrors()
            ->assertSee('Datos pendientes')->assertSee('dirección, correo electrónico, Código CABYS en 1 artículo.');

        $this->sell(Product::sole());
        $this->get(route('sales.receipt', Sale::sole()))
            ->assertSee('Comercial Ñandú S.A.')->assertSee('Cédula jurídica 3101123456')->assertSee('sin validez fiscal');
    }

    public function test_the_migration_keeps_the_totals_of_past_sales(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('En MySQL los cambios de tablas no se deshacen al terminar la prueba.');
        }

        $this->sell($this->product('0.35'), $this->product('0.35'), $this->product('0.35'))->assertHasNoErrors();
        $sale = Sale::sole();

        // Antes el impuesto se calculaba sobre la suma: 13 % de 1,05 = 0,14, y no 0,15.
        $this->rollBackTo('2026_12_29_200000_add_fiscal_data');
        $this->assertSame(13.0, (float) DB::table('sales')->value('tax_rate'));
        DB::table('sales')->update(['tax' => '0.14', 'total' => '1.19']);
        Artisan::call('migrate');

        $sale = Sale::sole();
        $this->assertSame('1.19', $sale->total);
        $this->assertSame([['rate' => '13.00', 'tax' => '0.14']], $sale->document()->taxes());
        $this->assertSame(['Factura', []], [$sale->document()->label(), $sale->document()->paymentLines()]);
    }
}
