<?php

namespace Tests\Unit;

use App\Support\ChartScale;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class ChartScaleTest extends TestCase
{
    /**
     * @param  list<float>  $expected
     */
    #[TestWith([0, [0.0]])]
    #[TestWith([4, [0.0, 1.0, 2.0, 3.0, 4.0]])]
    #[TestWith([7.2, [0.0, 2.0, 4.0, 6.0, 8.0]])]
    #[TestWith([1050, [0.0, 500.0, 1000.0, 1500.0]])]
    public function test_ticks_are_round_and_cover_the_maximum(float $max, array $expected): void
    {
        $this->assertSame($expected, ChartScale::ticks($max));
    }

    #[TestWith([2000, 8000, '2.000'])]
    #[TestWith([5000, 20000, '5 mil'])]
    #[TestWith([500000, 1500000, '0,5 M'])]
    #[TestWith([0, 1500000, '0'])]
    public function test_labels_share_the_unit_of_the_largest(float $value, float $max, string $expected): void
    {
        $this->assertSame($expected, ChartScale::label($value, $max));
    }
}
