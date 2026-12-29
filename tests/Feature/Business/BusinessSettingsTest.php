<?php

namespace Tests\Feature\Business;

use App\Enums\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\BusinessSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BusinessSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function page(): Testable
    {
        return Livewire::test('pages::business.edit');
    }

    private function soldProduct(): Product
    {
        $product = Product::factory()->create(['price' => '100.00']);
        $product->stock = 5;
        $product->save();

        return $product;
    }

    public function test_saved_settings_replace_the_configured_ones_everywhere(): void
    {
        $this->page()
            ->assertSet('currency', 'USD')
            ->set('business_name', '  Pulpería Ñandú ')
            ->set('currency', 'CRC')
            ->set('tax_rate', '13')
            ->set('timezone', 'America/Costa_Rica')
            ->set('paper', 'a4')
            ->set('low_stock', '7')
            ->call('save')
            ->assertHasNoErrors();

        // Como en una petición nueva: se parte otra vez de los valores del .env.
        config(['sisventas.business_name' => 'Otro', 'sisventas.currency' => 'USD', 'sisventas.tax_rate' => '0', 'sisventas.timezone' => 'UTC', 'sisventas.low_stock' => 5]);
        $this->get(route('dashboard'))->assertOk()->assertSee('con 7 unidades');

        $this->assertSame(
            ['Pulpería Ñandú', 'CRC', '13', 'America/Costa_Rica', 'a4', '7'],
            array_map(fn (string $name) => config("sisventas.{$name}"), array_slice(BusinessSettings::NAMES, 0, 6)),
        );

        Livewire::test('pages::sales.create')->call('addProduct', $this->soldProduct()->id)->call('save')->assertHasNoErrors();
        $sale = Sale::sole();
        $this->assertSame(['13.00', '113.00'], [$sale->items->sole()->tax_rate, $sale->total]);
        $this->get(route('sales.receipt', $sale))->assertSee('Pulpería Ñandú')->assertSee('CRC');
    }

    #[TestWith(['business_name', '   '])]
    #[TestWith(['currency', 'XXX'])]
    #[TestWith(['tax_rate', '101'])]
    #[TestWith(['tax_rate', '13,5'])]
    #[TestWith(['timezone', 'America/Atlantis'])]
    #[TestWith(['paper', 'a3'])]
    #[TestWith(['low_stock', '-1'])]
    public function test_invalid_values_save_nothing(string $field, string $value): void
    {
        $this->page()->set($field, $value)->call('save')->assertHasErrors($field);

        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_a_currency_set_only_in_the_environment_can_be_kept(): void
    {
        config(['sisventas.currency' => 'CAD']);

        $this->page()->set('tax_rate', '5')->call('save')->assertHasNoErrors();
        $this->assertSame('CAD', DB::table('settings')->where('name', 'currency')->value('value'));
    }

    public function test_a_sale_in_progress_is_rejected_when_the_tax_changes(): void
    {
        $form = Livewire::test('pages::sales.create')->call('addProduct', $this->soldProduct()->id);
        config(['sisventas.tax_rate' => '13']);

        $form->call('save')->assertHasErrors('items.0.unit_price')->assertSet('items.0.tax_rate', '13');
        $this->assertSame(0, Sale::count());

        $form->call('save')->assertHasNoErrors();
        $this->assertSame('113.00', Sale::sole()->total);
    }

    public function test_other_roles_cannot_use_the_component(): void
    {
        foreach ([Role::Seller, Role::Warehouse] as $role) {
            Livewire::actingAs(User::factory()->create(['role' => $role]))->test('pages::business.edit')->assertForbidden();
        }
    }

    public function test_the_system_keeps_working_before_the_migration_runs(): void
    {
        // Otra base, vacía: borrar la tabla aquí no se desharía en MySQL.
        config(['database.connections.empty' => ['driver' => 'sqlite', 'database' => ':memory:'], 'sisventas.currency' => 'PEN']);
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('empty');

        try {
            BusinessSettings::apply();
        } finally {
            DB::setDefaultConnection($default);
        }

        $this->assertSame('PEN', config('sisventas.currency'));
    }
}
