<?php

namespace Tests\Feature\Fiscal;

use App\Actions\Sales\CancelSale;
use App\Actions\Sales\RegisterNote;
use App\Actions\Sales\RegisterSale;
use App\Enums\NoteOperation;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\BusinessReport;
use App\Support\DocumentDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sisventas.country' => 'CR', 'sisventas.currency' => 'CRC', 'sisventas.tax_rate' => '13', 'sisventas.legal_name' => 'Emisor Original S.A.']);
        $this->admin = User::factory()->admin()->create(['name' => 'Ana Admin']);
        $this->actingAs($this->admin);
    }

    private function product(string $price = '10.00', int $stock = 10): Product
    {
        $product = Product::factory()->create(['price' => $price]);
        $product->stock = $stock;
        $product->save();

        return $product;
    }

    /**
     * @param  numeric-string  $discount
     */
    private function sale(Product $product, int $quantity = 1, string $discount = '0', ?Customer $customer = null): Sale
    {
        /** @var numeric-string $price */
        $price = $product->price;

        return app(RegisterSale::class)->handle($this->admin, ['customer_id' => $customer?->id, 'receipt_type' => 'invoice', 'payment_method' => 'sinpe', 'payment_detail' => null], [
            ['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => $price, 'discount' => $discount, 'tax_rate' => $product->effectiveTaxRate()],
        ])->refresh();
    }

    /**
     * Nota sobre la única línea de la venta.
     *
     * @param  numeric-string  $amount
     */
    private function note(Sale $sale, NoteOperation $operation, string $amount = '0', bool $restock = true): Document
    {
        $note = app(RegisterNote::class)->handle($this->admin, $sale, $operation, 'Prueba', [$sale->items()->sole()->id => $amount], $restock);
        $this->assertNotNull($note);

        return $note;
    }

    /**
     * @return list<string>
     */
    private function amounts(Document $document): array
    {
        return [$document->subtotal, $document->tax, $document->total];
    }

    public function test_a_document_never_follows_later_changes(): void
    {
        $product = $this->product();
        $product->update(['name' => 'Café original', 'fiscal_code' => '2399999000000']);
        $customer = Customer::factory()->create(['name' => 'Cliente original']);
        $sale = $this->sale($product, customer: $customer);

        $product->update(['name' => 'Otro nombre', 'code' => 'OTRO', 'fiscal_code' => null]);
        $customer->update(['name' => 'Otro cliente']);
        $this->admin->update(['name' => 'Otra persona']);
        config(['sisventas.legal_name' => 'Otro emisor', 'sisventas.currency' => 'USD', 'sisventas.country' => '']);

        foreach (['sales.receipt', 'sales.show'] as $route) {
            $this->get(route($route, $sale))->assertOk()
                ->assertSee('Café original')->assertSee('Cliente original')->assertSee('SINPE Móvil')->assertSee('CRC')
                ->assertDontSee('Otro nombre')->assertDontSee('Otro cliente');
        }

        $this->get(route('sales.receipt', $sale))->assertSee('Emisor Original S.A.')->assertSee('Ana Admin')->assertDontSee('ALTERADO');

        // La nota repite los datos de la venta, no los actuales del artículo.
        $note = $this->note($sale, NoteOperation::Return, '1');
        $this->assertSame(['Café original', '2399999000000'], [$note->content['lines'][0]['name'], $note->content['lines'][0]['fiscal_code']]);
        $this->assertSame(['CRC', 'Cliente original', 'Otro emisor'], [$note->currency, $note->customerName(), $note->content['issuer']['name']]);
    }

    public function test_issued_documents_cannot_be_changed_or_deleted(): void
    {
        $document = $this->sale($this->product())->document();

        foreach ([fn () => $document->update(['total' => '1.00']), fn () => $document->delete()] as $change) {
            try {
                $change();
                $this->fail('El documento se modificó.');
            } catch (LogicException) {
                $this->assertTrue(Document::sole()->isIntact());
            }
        }
    }

    #[TestWith(['total', '1.00'])]
    #[TestWith(['number', 99])]
    #[TestWith(['issued_at', '2020-01-01 00:00:00'])]
    #[TestWith(['content', null])]
    public function test_changes_made_in_the_database_are_reported(string $column, mixed $value): void
    {
        $sale = $this->sale($this->product());
        $value ??= str_replace('Emisor Original', 'Emisor Falso', (string) DB::table('documents')->value('content'));
        DB::table('documents')->update([$column => $value]);

        $this->assertFalse(Document::sole()->isIntact());
        $this->get(route('sales.show', $sale))->assertSee('no coincide con lo que se emitió');
        $this->get(route('sales.receipt', $sale))->assertSee('DOCUMENTO ALTERADO');
    }

    public function test_cancelling_issues_a_credit_note_for_everything(): void
    {
        $product = $this->product();
        $sale = $this->sale($product, 3, '5.00');
        Livewire::test('pages::sales.show', ['sale' => $sale])->call('cancel')->assertHasNoErrors()->assertSee('Nota de crédito 001-00001-0000000001');

        $sale->refresh();
        $note = $sale->notes()->sole();
        $this->assertSame(['25.00', '3.25', '28.25'], $this->amounts($note));
        $this->assertSame(['0.00', true, 10], [$sale->balance(), $sale->isCancelled(), $product->refresh()->stock]);
        $this->assertSame('Factura 001-00001-0000000001', $note->content['note']['references'][0]['label'] ?? null);

        $this->get(route('documents.receipt', $note))->assertOk()->assertSee('Corrige a: Factura 001-00001-0000000001')->assertDontSee('ANULADA');
        $this->get(route('sales.receipt', $sale))->assertSee('ANULADA')->assertSee('Nota de crédito 001-00001-0000000001');
        $this->get(route('sales.pdf', $sale))->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $this->get(route('documents.pdf', $note))->assertOk()->getContent());
    }

    public function test_partial_returns_add_up_to_exactly_what_was_charged(): void
    {
        // 3 × 3,33 − 0,01 = 9,98; impuesto 1,30.
        $product = $this->product('3.33');
        $sale = $this->sale($product, 3, '0.01');

        $first = $this->note($sale, NoteOperation::Return, '1');
        $this->assertSame(['3.33', '0.43', '3.76'], $this->amounts($first));
        $second = $this->note($sale, NoteOperation::Return, '1', restock: false);
        $third = $this->note($sale, NoteOperation::Return, '1');

        $this->assertSame('9.98', bcadd(bcadd($first->subtotal, $second->subtotal, 2), $third->subtotal, 2));
        $this->assertSame('1.30', bcadd(bcadd($first->tax, $second->tax, 2), $third->tax, 2));
        $this->assertSame(['0.00', false], [$sale->balance(), $sale->isCancelled()]);
        // Una de las tres llegó dañada y no volvió al stock.
        $this->assertSame(9, $product->refresh()->stock);
        $this->assertSame([1, 2, 3], $sale->notes()->pluck('number')->values()->all());

        $this->expectException(ValidationException::class);
        app(CancelSale::class)->handle($this->admin, $sale);
    }

    public function test_cancelling_after_other_notes_credits_only_the_rest(): void
    {
        $product = $this->product();
        $sale = $this->sale($product, 4);
        $this->note($sale, NoteOperation::Return, '1');
        $this->note($sale, NoteOperation::Discount, '6.00');
        $charge = $this->note($sale, NoteOperation::Charge, '20.00');

        $this->assertSame(['debit_note', '20.00', '2.60', '22.60'], [$charge->type, ...$this->amounts($charge)]);
        // 45,20 − 11,30 − 6,78 + 22,60.
        $this->assertSame('49.72', $sale->balance());

        app(CancelSale::class)->handle($this->admin, $sale);
        $last = $sale->notes()->last();
        $this->assertNotNull($last);
        $this->assertSame(['44.00', '5.72', '49.72'], $this->amounts($last));
        // Tres unidades a su precio, 30,00, y el resto del cargo en otra línea.
        $this->assertSame([[3, '30.00'], [1, '14.00']], array_map(fn (array $line): array => [$line['quantity'], $line['base']], $last->content['lines']));
        $this->assertSame(
            ['Factura 001-00001-0000000001', 'Nota de débito 001-00001-0000000001'],
            array_column($last->content['note']['references'] ?? [], 'label'),
        );
        $this->assertSame(['0.00', 10], [$sale->balance(), $product->refresh()->stock]);
    }

    public function test_credits_never_exceed_what_is_left(): void
    {
        $product = $this->product();
        $sale = $this->sale($product, 2);
        $id = $sale->items()->sole()->id;
        $page = Livewire::test('pages::sales.note', ['sale' => $sale])->set('reason', 'Prueba');

        $page->call('save')->assertHasErrors('amounts');
        $page->set("amounts.{$id}", '3')->call('save')->assertHasErrors("amounts.{$id}")->assertSee('Quedan 2 por devolver.');
        $page->set("amounts.{$id}", '1.5')->call('save')->assertHasErrors("amounts.{$id}");
        $page->set("amounts.{$id}", '-1')->call('save')->assertHasErrors("amounts.{$id}");
        $page->set('operation', 'discount')->assertSet('amounts', [])->set("amounts.{$id}", '20.01')->call('save')->assertHasErrors("amounts.{$id}");
        $page->set("amounts.{$id}", '1.001')->call('save')->assertHasErrors("amounts.{$id}");
        $page->set('operation', 'void')->call('save')->assertHasErrors('operation');
        $page->set('operation', 'return')->set('amounts', ['999999' => '1'])->call('save')->assertHasErrors('amounts');
        $page->set('amounts', [$id => '1'])->set('reason', '  ')->call('save')->assertHasErrors('reason');

        $this->assertSame([1, 8], [Document::count(), $product->refresh()->stock]);
    }

    public function test_an_admin_registers_a_note_from_the_page(): void
    {
        $product = $this->product();
        $sale = $this->sale($product, 2);

        Livewire::test('pages::sales.note', ['sale' => $sale])
            ->set('amounts.'.$sale->items()->sole()->id, '1')
            ->assertSet('totals.total', '11.30')
            ->set('restock', false)->set('reason', 'Llegó <b>roto</b>')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('sales.show', $sale));

        $this->assertSame(8, $product->refresh()->stock);
        $this->get(route('sales.show', $sale))->assertSee('Llegó <b>roto</b>')->assertSee('Con notas')->assertSee('Total después de notas');
        $this->get(route('sales.index', ['search' => '001-00001-0000000001']))->assertSee('Con notas:');
    }

    public function test_only_administrators_correct_and_sellers_see_the_notes(): void
    {
        $sale = $this->sale($this->product());
        $note = $this->note($sale, NoteOperation::Return, '1');

        $this->actingAs(User::factory()->create(['role' => Role::Seller]));
        $this->get(route('sales.note', $sale))->assertForbidden();
        $this->get(route('sales.show', $sale))->assertOk()->assertDontSee('Corregir');
        $this->get(route('documents.pdf', $note))->assertOk();

        $this->actingAs(User::factory()->create(['role' => Role::Warehouse]));
        $this->get(route('documents.pdf', $note))->assertForbidden();
        $this->get(route('documents.receipt', $note))->assertForbidden();
    }

    public function test_sales_without_a_number_are_cancelled_without_a_note(): void
    {
        $product = $this->product();
        $sale = $this->sale($product, 2);
        DB::table('documents')->delete();
        DB::table('sales')->update(['number' => null, 'payment_method' => null]);
        $sale->refresh();

        $this->get(route('sales.show', $sale))->assertOk()->assertSee('Sin registrar')->assertDontSee('Corregir');
        $this->get(route('sales.pdf', $sale))->assertOk();
        $this->get(route('sales.note', $sale))->assertRedirect(route('sales.show', $sale));

        app(CancelSale::class)->handle($this->admin, $sale);
        $this->assertSame([0, 10, true], [Document::count(), $product->refresh()->stock, $sale->isCancelled()]);
    }

    public function test_the_dashboard_counts_notes(): void
    {
        $product = $this->product();
        $sale = $this->sale($product, 4);
        $this->note($sale, NoteOperation::Return, '1');
        $this->note($sale, NoteOperation::Discount, '10.00');
        $gone = $this->sale($this->product());
        $this->note($gone, NoteOperation::Return, '1');

        $report = new BusinessReport(7);
        $this->assertSame(['22.60', 2], [$report->sales()['total'], $report->sales()['count']]);
        $this->assertSame('22.60', $report->dailySales()[6]['total']);
        $this->assertSame([['name' => $product->name, 'units' => 3, 'amount' => '20.00']], $report->topProducts());
    }

    public function test_the_migration_issues_documents_for_numbered_sales(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('En MySQL los cambios de tablas no se deshacen al terminar la prueba.');
        }

        $numbered = $this->sale($this->product());
        $old = $this->sale($this->product());
        DB::table('sales')->where('id', $old->id)->update(['number' => null]);

        Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_12_29_210000_create_documents_table.php']);
        Artisan::call('migrate');

        $document = Document::sole();
        $this->assertSame([$numbered->id, '11.30', true], [$document->sale_id, $document->total, $document->isIntact()]);
        $this->assertSame($document->content, DocumentDraft::forSale($numbered->refresh())->content);
    }
}
