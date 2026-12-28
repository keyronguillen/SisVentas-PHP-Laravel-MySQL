<?php

namespace Tests\Feature\Catalog;

use App\Enums\Role;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class CategoriesTest extends TestCase
{
    use RefreshDatabase;

    private function page(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => Role::Warehouse]))->test('pages::categories.index');
    }

    public function test_a_category_can_be_created_edited_and_deactivated(): void
    {
        $page = $this->page()->call('create')->set('name', '  Bebidas ')->call('save')->assertHasNoErrors();

        $category = Category::sole();
        $this->assertSame('Bebidas', $category->name);
        $this->assertNull($category->description);
        $this->assertTrue($category->is_active);

        $page->call('edit', $category->id)->set('description', 'Frías')->call('save')->assertHasNoErrors();
        $this->assertSame('Frías', $category->refresh()->description);

        $page->call('toggleActive', $category->id);
        $this->assertFalse($category->refresh()->is_active);
    }

    public function test_names_are_required_and_unique(): void
    {
        Category::factory()->create(['name' => 'Bebidas']);

        $this->page()
            ->call('create')->call('save')->assertHasErrors(['name' => 'required'])
            ->set('name', 'Bebidas')->call('save')->assertHasErrors(['name' => 'unique']);
    }

    public function test_other_roles_cannot_use_the_component(): void
    {
        Livewire::actingAs(User::factory()->create())->test('pages::categories.index')->assertForbidden();
    }
}
