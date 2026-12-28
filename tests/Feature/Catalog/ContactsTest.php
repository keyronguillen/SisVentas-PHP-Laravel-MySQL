<?php

namespace Tests\Feature\Catalog;

use App\Enums\ContactType;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ContactsTest extends TestCase
{
    use RefreshDatabase;

    private function page(ContactType $type, Role $role = Role::Admin): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => $role]))
            ->test('pages::contacts.index', ['contactType' => $type->value]);
    }

    #[TestWith([ContactType::Customer, Role::Seller])]
    #[TestWith([ContactType::Supplier, Role::Warehouse])]
    public function test_a_contact_can_be_created_edited_and_deactivated(ContactType $type, Role $role): void
    {
        $page = $this->page($type, $role)
            ->call('create')
            ->set('name', 'Ana Mora')
            ->set('document_type', 'identity')
            ->set('document_number', '123456789')
            ->set('email', 'Ana@Example.com')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Documento de identidad 123456789');

        $contact = $type->model()::sole();
        $this->assertSame('ana@example.com', $contact->email);
        $this->assertNull($contact->phone);
        $this->assertSame(1, Customer::count() + Supplier::count());

        $page->call('edit', $contact->id)->assertSet('name', 'Ana Mora')->set('phone', '8888-0000')->call('save')->assertHasNoErrors();
        $this->assertSame('8888-0000', $contact->refresh()->phone);

        $page->call('toggleActive', $contact->id);
        $this->assertFalse($contact->refresh()->is_active);
    }

    public function test_several_contacts_can_have_no_document(): void
    {
        $page = $this->page(ContactType::Customer);

        foreach (['Ana', 'Luis'] as $name) {
            $page->call('create')->set('name', $name)->call('save')->assertHasNoErrors();
        }

        $this->assertSame(2, Customer::whereNull('document_number')->count());
    }

    public function test_the_document_must_be_complete_valid_and_unique(): void
    {
        $customer = Customer::factory()->create();

        $this->page(ContactType::Customer)->call('create')->set('name', 'Ana')
            ->set('document_number', $customer->document_number)->call('save')->assertHasErrors('document_type')
            ->set('document_type', 'inventado')->call('save')->assertHasErrors('document_type')
            ->set('document_type', 'identity')->call('save')->assertHasErrors(['document_number' => 'unique'])
            ->set('document_type', 'passport')->call('save')->assertHasNoErrors();

        $this->page(ContactType::Supplier)->call('create')->set('name', 'Ana')
            ->set('document_type', 'identity')->set('document_number', $customer->document_number)
            ->call('save')->assertHasNoErrors();
    }

    #[TestWith([ContactType::Customer, Role::Warehouse])]
    #[TestWith([ContactType::Supplier, Role::Seller])]
    public function test_the_wrong_role_is_rejected(ContactType $type, Role $role): void
    {
        $this->page($type, $role)->assertForbidden();
    }

    public function test_losing_the_role_blocks_an_open_page(): void
    {
        $customer = Customer::factory()->create();
        $page = $this->page(ContactType::Customer, Role::Seller);

        $user = auth()->user();
        $user->role = Role::Warehouse;
        $user->save();

        $page->call('toggleActive', $customer->id)->assertForbidden();
        $this->assertTrue($customer->refresh()->is_active);
    }
}
