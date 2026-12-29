<?php

namespace App\Actions\Demo;

use App\Actions\Purchases\RegisterPurchase;
use App\Actions\Purchases\RegisterPurchasePayment;
use App\Actions\Sales\CancelSale;
use App\Actions\Sales\RegisterPayment;
use App\Actions\Sales\RegisterSale;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Simula una tienda pequeña durante los últimos 90 días, con las mismas reglas de stock
 * que las compras y ventas reales.
 */
class LoadDemoData
{
    private const DAYS = 90;

    /** Sin reposiciones al final, para que el panel tenga artículos por reponer. */
    private const DAYS_WITHOUT_RESTOCK = 12;

    /**
     * Categoría => [proveedor, [artículo, precio, unidades que se venden por semana]].
     */
    private const CATALOG = [
        'Abarrotes' => ['Distribuidora El Roble', [
            ['Arroz 1 kg', '1.85', 16], ['Frijoles negros 800 g', '2.10', 11], ['Azúcar 1 kg', '1.35', 12],
            ['Aceite de girasol 1 L', '3.40', 8], ['Pasta corta 500 g', '1.10', 9], ['Sal 500 g', '0.55', 4],
        ]],
        'Bebidas' => ['Bebidas del Valle', [
            ['Café molido 500 g', '6.90', 10], ['Agua 1,5 L', '0.95', 18], ['Refresco de cola 2 L', '2.25', 14],
            ['Jugo de naranja 1 L', '2.60', 7], ['Té de manzanilla, 20 sobres', '1.75', 3],
        ]],
        'Lácteos' => ['Lácteos La Pradera', [
            ['Leche entera 1 L', '1.30', 20], ['Queso fresco 400 g', '4.20', 7], ['Yogur natural 1 kg', '3.15', 6],
            ['Mantequilla 250 g', '2.80', 5],
        ]],
        'Limpieza' => ['Distribuidora El Roble', [
            ['Detergente en polvo 1 kg', '4.50', 5], ['Cloro 1 L', '1.20', 6], ['Jabón de barra', '0.85', 9],
            ['Esponjas, paquete de 3', '1.60', 4],
        ]],
        'Papelería' => ['Papelera Central', [
            ['Cuaderno rayado 100 hojas', '1.95', 6], ['Bolígrafo azul', '0.45', 12], ['Resma de papel, 500 hojas', '6.75', 3],
        ]],
    ];

    private const CUSTOMERS = [
        'Lucía Fernández', 'Marcos Peña', 'Restaurante La Esquina', 'Elena Castro', 'Taller Hermanos Soto',
        'Andrés Molina', 'Escuela Los Pinos', 'Carmen Ibáñez',
    ];

    private readonly Randomizer $random;

    /** Aparte, para que los créditos no cambien qué se vende. */
    private readonly Randomizer $creditRandom;

    private readonly Randomizer $purchaseRandom;

    /** @var array<int, int> Unidades de cada artículo durante la simulación. */
    private array $stock = [];

    public function __construct(
        private readonly RegisterPurchase $registerPurchase,
        private readonly RegisterPurchasePayment $registerPurchasePayment,
        private readonly RegisterSale $registerSale,
        private readonly CancelSale $cancelSale,
        private readonly RegisterPayment $registerPayment,
    ) {
        // Con una semilla fija, los ejemplos se parecen siempre.
        $this->random = new Randomizer(new Mt19937(2026));
        $this->creditRandom = new Randomizer(new Mt19937(2027));
        $this->purchaseRandom = new Randomizer(new Mt19937(2028));
    }

    /**
     * @return array{products: int, purchases: int, sales: int}
     */
    public function handle(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            if (DB::table('demo_records')->exists()) {
                throw new RuntimeException('Los datos de ejemplo ya están cargados. Para empezar de nuevo, bórralos antes con demo:borrar.');
            }

            if (Sale::query()->exists() || Purchase::query()->exists()) {
                throw new RuntimeException('Ya tienes compras o ventas registradas, y los ejemplos se mezclarían con tus cifras. No se ha cargado nada.');
            }

            $products = $this->catalog();
            $customers = array_map(fn (int $i): int => $this->mark(Customer::create([
                'name' => self::CUSTOMERS[$i],
                'document_type' => 'identity',
                'document_number' => sprintf('EJEMPLO-%03d', $i + 1),
                'email' => sprintf('cliente%d@example.com', $i + 1),
            ])), array_keys(self::CUSTOMERS));

            $this->simulate($user, $products, $customers);

            return ['products' => count($products), 'purchases' => Purchase::query()->count(), 'sales' => Sale::query()->count()];
        });
    }

    /**
     * @return array<int, array{supplier: int, price: numeric-string, weekly: int}>
     */
    private function catalog(): array
    {
        $products = $suppliers = [];

        foreach (self::CATALOG as $categoryName => [$supplierName, $items]) {
            // Si ya tenías esa categoría se usa la tuya, que no se marca como ejemplo.
            $category = Category::query()->firstOrCreate(['name' => $categoryName]);

            if ($category->wasRecentlyCreated) {
                $this->mark($category);
            }

            $suppliers[$supplierName] ??= $this->mark(Supplier::create([
                'name' => $supplierName,
                'document_type' => 'tax_id',
                'document_number' => sprintf('EJEMPLO-%03d', count($suppliers) + 1),
            ]));

            foreach ($items as [$name, $price, $weekly]) {
                $id = $this->mark(new Product([
                    'category_id' => $category->id,
                    'code' => $this->barcode(count($products) + 1),
                    'name' => $name,
                    'price' => $price,
                ]));
                $products[$id] = ['supplier' => $suppliers[$supplierName], 'price' => $price, 'weekly' => $weekly];
            }
        }

        return $products;
    }

    /**
     * @param  array<int, array{supplier: int, price: numeric-string, weekly: int}>  $products
     * @param  list<int>  $customers
     */
    private function simulate(User $user, array $products, array $customers): void
    {
        $now = CarbonImmutable::now(config()->string('sisventas.timezone'));

        for ($ago = self::DAYS - 1; $ago >= 0; $ago--) {
            $day = $now->startOfDay()->subDays($ago);
            $first = $ago === self::DAYS - 1;

            if ($first || ($day->isTuesday() && $ago > self::DAYS_WITHOUT_RESTOCK)) {
                $this->restock($user, $products, $day->setTime(7, 30));
            }

            $sales = match (true) {
                $day->isSunday() => $this->random->getInt(1, 3),
                $day->isSaturday() => $this->random->getInt(6, 9),
                default => $this->random->getInt(3, 6),
            };
            $minutes = [];

            for ($i = 0; $i < $sales; $i++) {
                $minutes[] = $this->random->getInt(8 * 60, 18 * 60);
            }

            sort($minutes);

            foreach ($minutes as $minute) {
                $at = $day->addMinutes($minute);

                if ($at->lessThan($now)) {
                    $this->sell($user, $products, $customers, $at);
                }
            }
        }
    }

    /**
     * Una compra por proveedor con lo que esté por debajo de semana y media de ventas.
     *
     * @param  array<int, array{supplier: int, price: numeric-string, weekly: int}>  $products
     */
    private function restock(User $user, array $products, CarbonImmutable $at): void
    {
        $orders = [];

        foreach ($products as $id => $product) {
            $stock = $this->stock[$id] ?? 0;

            if ($stock < $product['weekly'] * 1.5) {
                $quantity = $product['weekly'] * 3 - $stock;
                $orders[$product['supplier']][] = ['product_id' => $id, 'quantity' => $quantity, 'unit_cost' => bcmul($product['price'], '0.68', 2)];
                $this->stock[$id] = $stock + $quantity;
            }
        }

        foreach ($orders as $supplier => $items) {
            $onCredit = $this->purchaseRandom->getInt(1, 100) <= 40;
            $purchase = $this->registerPurchase->handle($user, [
                'supplier_id' => $supplier,
                'receipt_type' => 'invoice',
                'receipt_number' => 'EJ-'.$at->format('ymd'),
                'purchased_on' => $at->toDateString(),
                'tax_rate' => $this->taxRate(),
                'due_on' => $onCredit ? $at->addDays(30)->toDateString() : null,
                'payment' => $onCredit ? null : ['method' => 'transfer', 'detail' => null, 'amount' => null],
            ], $items, $at);
            $this->backdate($purchase, $at);

            // Uno de cada cinco créditos se queda sin pagar al vencer.
            if ($onCredit && $this->purchaseRandom->getInt(1, 5) > 1 && $at->addDays(28)->isPast()) {
                $this->registerPurchasePayment->handle($user, $purchase, 'transfer', null, $purchase->due(), at: $at->addDays(28));
            }
        }
    }

    /**
     * @param  array<int, array{supplier: int, price: numeric-string, weekly: int}>  $products
     * @param  list<int>  $customers
     */
    private function sell(User $user, array $products, array $customers, CarbonImmutable $at): void
    {
        $items = [];

        for ($i = $this->random->getInt(1, 4); $i > 0; $i--) {
            $id = $this->pick($products, array_column($items, 'product_id'));

            if ($id === null) {
                break;
            }

            $quantity = min($this->stock[$id], $this->random->getInt(1, 4));
            $this->stock[$id] -= $quantity;
            $hasDiscount = $this->random->getInt(1, 100) <= 8;
            $items[] = [
                'product_id' => $id,
                'quantity' => $quantity,
                'unit_price' => $products[$id]['price'],
                'discount' => $hasDiscount ? bcmul(Money::line($quantity, $products[$id]['price']), '0.10', 2) : '0',
                'tax_rate' => $this->taxRate(),
            ];
        }

        if ($items === []) {
            return;
        }

        $customer = $this->random->getInt(1, 100) <= 55 ? null : $customers[$this->random->getInt(0, count($customers) - 1)];
        $method = ['cash', 'card', 'transfer'][$this->random->getInt(0, 2)];
        $onCredit = $customer !== null && $this->creditRandom->getInt(1, 100) <= 15;

        $sale = $this->registerSale->handle($user, [
            'customer_id' => $customer,
            'receipt_type' => 'ticket',
            'due_on' => $onCredit ? $at->addDays(30)->toDateString() : null,
            'payments' => $onCredit ? [] : [['method' => $method, 'detail' => null, 'amount' => null]],
        ], $items, $at);

        if ($this->random->getInt(1, 100) <= 2) {
            $this->cancelSale->handle($user, $sale, $at->addMinute());

            if (bccomp($sale->due(), '0', 2) < 0) {
                $this->registerPayment->handle($user, $sale, $method, null, $sale->paid, refund: true, at: $at->addMinutes(2));
            }

            foreach ($items as $item) {
                $this->stock[$item['product_id']] += $item['quantity'];
            }

            return;
        }

        if ($onCredit) {
            $this->payInstalments($user, $sale, $method, $at);
        }
    }

    /**
     * La mitad a las dos semanas y el resto a las cuatro; uno de cada cuatro clientes se retrasa.
     */
    private function payInstalments(User $user, Sale $sale, string $method, CarbonImmutable $at): void
    {
        $isLate = $this->creditRandom->getInt(1, 4) === 1;

        foreach ([[14, bcdiv($sale->total, '2', 2)], [28, null]] as [$days, $amount]) {
            if ($at->addDays($days)->isPast() && ($amount !== null || ! $isLate)) {
                $this->registerPayment->handle($user, $sale, $method, null, $amount ?? $sale->due(), at: $at->addDays($days));
            }
        }
    }

    /**
     * Elige un artículo con stock; los que más se venden salen más.
     *
     * @param  array<int, array{supplier: int, price: numeric-string, weekly: int}>  $products
     * @param  list<int>  $except
     */
    private function pick(array $products, array $except): ?int
    {
        $available = array_filter($products, fn (array $product, int $id): bool => $this->stock[$id] > 0 && ! in_array($id, $except, true), ARRAY_FILTER_USE_BOTH);

        if ($available === []) {
            return null;
        }

        $target = $this->random->getInt(1, array_sum(array_column($available, 'weekly')));

        foreach ($available as $id => $product) {
            $target -= $product['weekly'];

            if ($target <= 0) {
                return $id;
            }
        }

        return null;
    }

    private function mark(Model $model): int
    {
        $model->save();
        DB::table('demo_records')->insert(['table_name' => $model->getTable(), 'record_id' => $model->getKey()]);

        return (int) $model->getKey();
    }

    private function backdate(Model $model, CarbonImmutable $at): void
    {
        $model->forceFill(['created_at' => $at->utc(), 'updated_at' => $at->utc()])->save();
    }

    /**
     * EAN-13 con prefijo 200, reservado para uso interno: no coincide con ningún producto real.
     */
    private function barcode(int $number): string
    {
        $digits = sprintf('200%09d', $number);
        $sum = 0;

        foreach (str_split($digits) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 1 : 3);
        }

        return $digits.((10 - $sum % 10) % 10);
    }

    /**
     * @return numeric-string
     */
    private function taxRate(): string
    {
        /** @var numeric-string $rate */
        $rate = (string) config('sisventas.tax_rate');

        return $rate;
    }
}
