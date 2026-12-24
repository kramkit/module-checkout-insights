<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Test\Unit;

use KramKit\CheckoutInsights\Model\LayoutSignal;
use PHPUnit\Framework\TestCase;

class LayoutSignalTest extends TestCase
{
    public function testBothDirectionsAndInsufficientEvidence(): void
    {
        $a = ['displays' => 1000, 'direct_submissions' => 290];
        $b = ['displays' => 1000, 'direct_submissions' => 500];
        self::assertSame('alternate', LayoutSignal::leading($a, $b));
        self::assertSame('control', LayoutSignal::leading($b, $a));
        self::assertNull(LayoutSignal::leading($a, ['displays' => 1000, 'direct_submissions' => 300]));
        self::assertNull(LayoutSignal::leading($a, $b + ['hosted_handoffs' => 1]));
        self::assertNull(LayoutSignal::leading($a, ['displays' => 99, 'direct_submissions' => 95]));
        self::assertNull(LayoutSignal::leading($a, ['displays' => 101, 'direct_submissions' => 102]));
    }
}
