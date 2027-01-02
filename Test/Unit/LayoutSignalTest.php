<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Test\Unit;

use KramKit\CheckoutInsights\Model\LayoutSignal;
use PHPUnit\Framework\TestCase;

class LayoutSignalTest extends TestCase
{
    public function testBothDirectionsAndInsufficientEvidence(): void
    {
        $a = ['measurable_displays' => 1000, 'paid_purchases' => 290];
        $b = ['measurable_displays' => 1000, 'paid_purchases' => 500, 'hosted_handoffs' => 700];
        self::assertSame('alternate', LayoutSignal::leading($a, $b));
        self::assertSame('control', LayoutSignal::leading($b, $a));
        self::assertNull(LayoutSignal::leading($a, ['measurable_displays' => 1000, 'paid_purchases' => 300]));
        self::assertNull(LayoutSignal::leading($a, ['measurable_displays' => 1000, 'direct_submissions' => 500]));
        self::assertNull(LayoutSignal::leading($a, ['measurable_displays' => 99, 'paid_purchases' => 95]));
        self::assertNull(LayoutSignal::leading($a, ['measurable_displays' => 101, 'paid_purchases' => 102]));
    }
}
