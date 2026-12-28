<?php

namespace Tests\Feature\Catalog;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ProductsTest extends TestCase
{
    use RefreshDatabase;

    private function page(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => Role::Warehouse]))->test('pages::products.index');
    }

    private function fill(Testable $page, Category $category): Testable
    {
        return $page->call('create')
            ->set('category_id', (string) $category->id)
            ->set('code', '7501234567890')
            ->set('name', 'Café molido')
            ->set('price', '12.50');
    }

    public function test_a_product_starts_with_no_stock(): void
    {
        $category = Category::factory()->create();

        $this->fill($this->page(), $category)->call('save')->assertHasNoErrors()->assertSee('Café molido');

        $product = Product::sole();
        $this->assertSame('12.50', $product->price);
        $this->assertSame(0, $product->stock);
        $this->assertTrue($product->category->is($category));
    }

    public function test_editing_keeps_the_stock(): void
    {
        $product = Product::factory()->create();
        $product->stock = 7;
        $product->save();

        $this->page()->call('edit', $product->id)->set('price', '99')->call('save')->assertHasNoErrors();

        $product->refresh();
        $this->assertSame('99.00', $product->price);
        $this->assertSame(7, $product->stock);
    }

    #[TestWith(['-1'])]
    #[TestWith(['1.999'])]
    #[TestWith(['gratis'])]
    #[TestWith(['10000000000'])]
    public function test_invalid_prices_are_rejected(string $price): void
    {
        $this->fill($this->page(), Category::factory()->create())->set('price', $price)->call('save')->assertHasErrors('price');
        $this->assertSame(0, Product::count());
    }

    public function test_codes_are_unique(): void
    {
        $product = Product::factory()->create(['code' => '7501234567890']);

        $this->fill($this->page(), $product->category)->call('save')->assertHasErrors(['code' => 'unique']);
    }

    public function test_an_inactive_category_is_only_valid_for_products_already_in_it(): void
    {
        $inactive = Category::factory()->inactive()->create();
        $other = Category::factory()->inactive()->create();
        $product = Product::factory()->for($inactive)->create();

        $this->fill($this->page(), $inactive)->call('save')->assertHasErrors('category_id');
        $this->page()->call('edit', $product->id)->call('save')->assertHasNoErrors();
        $this->page()->call('edit', $product->id)->set('category_id', (string) $other->id)->call('save')->assertHasErrors('category_id');
    }

    public function test_products_are_filtered_by_code_and_category(): void
    {
        $coffee = Product::factory()->create(['name' => 'Café', 'code' => 'CAF-1']);
        Product::factory()->create(['name' => 'Jabón', 'code' => 'JAB-1']);

        $this->page()->set('search', 'caf-')->assertSee('CAF-1')->assertDontSee('JAB-1');
        $this->page()->set('categoryFilter', (string) $coffee->category_id)->assertSee('CAF-1')->assertDontSee('JAB-1');
    }
}
