<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Support\BusinessReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // En Costa Rica (UTC-6) todavía son las 20:00 del día 10.
        config(['sisventas.timezone' => 'America/Costa_Rica']);
        $this->travelTo('2026-03-11 02:00:00');
    }

    private function sale(string $createdAt, string $total, ?Product $product = null, int $quantity = 1, bool $cancelled = false): Sale
    {
        $sale = Sale::create([
            'user_id' => User::factory()->create()->id, 'receipt_type' => 'ticket', 'tax_rate' => '0',
            'subtotal' => $total, 'tax' => '0', 'total' => $total, 'created_at' => $createdAt,
            'cancelled_at' => $cancelled ? now() : null,
        ]);

        if ($product !== null) {
            $sale->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => '2.00', 'discount' => '0.50']);
        }

        return $sale;
    }

    private function purchase(string $date, string $total, bool $cancelled = false): void
    {
        Purchase::create([
            'supplier_id' => Supplier::factory()->create()->id, 'user_id' => User::factory()->create()->id,
            'receipt_type' => 'invoice', 'purchased_on' => $date, 'tax_rate' => '0',
            'subtotal' => $total, 'tax' => '0', 'total' => $total, 'cancelled_at' => $cancelled ? now() : null,
        ]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_sales_are_grouped_by_the_local_day(): void
    {
        $this->sale('2026-03-11 01:30:00', '10.10'); // 19:30 del día 10
        $this->sale('2026-03-10 06:00:00', '0.20');  // 00:00 del día 10
        $this->sale('2026-03-10 05:59:59', '5.00');  // 23:59 del día 9
        $this->sale('2026-03-04 06:00:00', '1.00');  // primer instante del periodo
        $this->sale('2026-03-10 12:00:00', '99.00', cancelled: true);

        $report = new BusinessReport(7);
        $days = array_column(array_map(fn ($day) => [$day['date']->toDateString(), $day['total']], $report->dailySales()), 1, 0);

        $this->assertSame([
            '2026-03-04' => '1.00', '2026-03-05' => '0.00', '2026-03-06' => '0.00', '2026-03-07' => '0.00',
            '2026-03-08' => '0.00', '2026-03-09' => '5.00', '2026-03-10' => '10.30',
        ], $days);
        $this->assertSame(['total' => '16.30', 'count' => 4, 'average' => '4.08', 'change' => null], $report->sales());
    }

    public function test_the_previous_period_stops_at_the_same_time_of_day(): void
    {
        $this->sale('2026-03-10 12:00:00', '30.00');
        $this->sale('2026-03-04 01:59:00', '20.00');
        $this->sale('2026-03-04 02:01:00', '500.00'); // más tarde que «ahora hace 7 días»: no se compara

        $this->assertSame(50, (new BusinessReport(7))->sales()['change']);
    }

    public function test_purchases_use_their_own_date(): void
    {
        $this->purchase('2026-03-10', '7.25');
        $this->purchase('2026-03-10', '1.00');
        $this->purchase('2026-03-03', '50.00');
        $this->purchase('2026-03-09', '80.00', cancelled: true);

        $report = new BusinessReport(7);

        $this->assertSame(['total' => '8.25', 'count' => 2], $report->purchases());
        $this->assertSame('8.25', $report->dailyPurchases()[6]['total']);
    }

    public function test_top_products_ignore_cancelled_and_old_sales(): void
    {
        [$coffee, $soap] = Product::factory()->count(2)->sequence(['name' => 'Café'], ['name' => 'Jabón'])->create();
        $this->sale('2026-03-10 12:00:00', '5.50', $coffee, 3);
        $this->sale('2026-03-09 12:00:00', '3.50', $coffee, 2);
        $this->sale('2026-03-09 12:00:00', '7.50', $soap, 4);
        $this->sale('2026-03-09 12:00:00', '99.00', $soap, 50, cancelled: true);
        $this->sale('2026-01-01 12:00:00', '99.00', $soap, 50);

        $this->assertSame([
            ['name' => 'Café', 'units' => 5, 'amount' => '9.00'],
            ['name' => 'Jabón', 'units' => 4, 'amount' => '7.50'],
        ], (new BusinessReport(30))->topProducts());
    }

    public function test_each_role_sees_only_its_figures(): void
    {
        Product::factory()->create(['name' => 'Arroz agotado']);
        $sections = ['Ventas por día', 'Artículos más vendidos', 'Compras por día', 'Por reponer', 'Arroz agotado'];
        $visible = ['administrador' => $sections, 'vendedor' => array_slice($sections, 0, 2), 'almacen' => array_slice($sections, 2)];

        foreach (Role::cases() as $role) {
            $page = $this->actingAs(User::factory()->create(['role' => $role]))->get(route('dashboard'))->assertOk();

            foreach ($sections as $section) {
                in_array($section, $visible[$role->value], true) ? $page->assertSee($section) : $page->assertDontSee($section);
            }
        }
    }

    public function test_the_period_can_change_and_unknown_values_are_ignored(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->sale('2026-01-15 12:00:00', '1234.00');

        Livewire::test('pages::dashboard')->assertViewHas('period', 30)->assertDontSee('1.234,00')
            ->set('days', '90')->assertViewHas('period', 90)->assertSee('1.234,00')
            ->set('days', '100000')->assertViewHas('period', 30);
    }
}
