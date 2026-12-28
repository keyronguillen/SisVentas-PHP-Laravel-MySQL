<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /**
     * @param  numeric-string  $price
     * @param  numeric-string  $rate
     */
    #[TestWith([3, '0.10', '0', '0.30', '0.00', '0.30'])]
    #[TestWith([1, '10.50', '13', '10.50', '1.37', '11.87'])]
    #[TestWith([1, '0.05', '10', '0.05', '0.01', '0.06'])]
    #[TestWith([1, '0.04', '10', '0.04', '0.00', '0.04'])]
    #[TestWith([1, '.5', '18.', '0.50', '0.09', '0.59'])]
    #[TestWith([100000, '9999999.99', '100', '999999999000.00', '999999999000.00', '1999999998000.00'])]
    public function test_totals_are_exact(int $quantity, string $price, string $rate, string $subtotal, string $tax, string $total): void
    {
        $this->assertSame(
            compact('subtotal', 'tax', 'total'),
            Money::totals([['quantity' => $quantity, 'price' => $price]], $rate),
        );
    }

    public function test_no_lines_add_up_to_zero(): void
    {
        $this->assertSame(['subtotal' => '0.00', 'tax' => '0.00', 'total' => '0.00'], Money::totals([], '13'));
    }

    public function test_a_discount_never_makes_a_line_negative(): void
    {
        $this->assertSame('9.50', Money::line(2, '5.00', '0.50'));
        $this->assertSame('0.00', Money::line(2, '5.00', '10.01'));
    }
}
