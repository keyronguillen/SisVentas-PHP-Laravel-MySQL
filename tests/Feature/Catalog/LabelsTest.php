<?php

namespace Tests\Feature\Catalog;

use App\Enums\LabelFormat;
use App\Enums\Role;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LabelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => Role::Warehouse]));
    }

    private function form(string $code, string $quantity): Testable
    {
        $product = Product::factory()->create(['code' => $code, 'price' => '10.00']);

        return Livewire::test('pages::products.labels')->call('addProduct', $product->id)->set('items.0.quantity', $quantity);
    }

    /**
     * 31 etiquetas: en carta caben 30 por hoja, en A4 24 y en rollo una.
     */
    #[TestWith([LabelFormat::Letter, 2, '612.000 792.000'])]
    #[TestWith([LabelFormat::A4, 2, '595.276 841.890'])]
    #[TestWith([LabelFormat::Roll, 31, '141.732 70.866'])]
    public function test_labels_fill_exact_pages(LabelFormat $format, int $pages, string $size): void
    {
        $page = $this->form('7441001600012', '31')->set('format', $format->value)->call('download')->assertHasNoErrors()->assertFileDownloaded('etiquetas.pdf');
        $pdf = base64_decode($page->effects['download']['content']);

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame($pages, preg_match_all('#/Type /Page\b#', $pdf));
        $this->assertStringContainsString("/MediaBox [0.000 0.000 {$size}]", $pdf);
    }

    public function test_the_price_includes_the_tax(): void
    {
        config(['sisventas.tax_rate' => '13']);

        $this->form('ABC', '1')->assertSee('11,30');
    }

    public function test_unreadable_codes_are_reported(): void
    {
        $this->form(str_repeat('W', 40), '1')->call('download')->assertHasErrors('items.0.product_id')->assertNoFileDownloaded();
        $this->form('PIÑA', '1')->call('download')->assertHasErrors('items.0.product_id');
    }

    public function test_quantities_are_limited(): void
    {
        Livewire::test('pages::products.labels')->call('download')->assertHasErrors('items');
        $this->form('A1', '0')->call('download')->assertHasErrors('items.0.quantity');
        $this->form('A2', '200')->call('addProduct', Product::factory()->create()->id)->set('items.1.quantity', '101')->call('download')->assertHasErrors('items');
    }

    public function test_sellers_cannot_open_labels(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Seller]))->get(route('products.labels'))->assertForbidden();
    }

    public function test_product_codes_must_be_printable(): void
    {
        Livewire::test('pages::products.index')->set('code', 'PIÑA-1')->call('save')->assertHasErrors(['code' => 'ascii']);
    }
}
