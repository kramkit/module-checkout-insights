<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Model;

/** Conservative descriptive comparison of paid purchase rates. */
class LayoutSignal
{
    public const MINIMUM = 100;

    public static function leading(array $control, array $alternate): ?string
    {
        $ranges = [];
        foreach (['control' => $control, 'alternate' => $alternate] as $variant => $row) {
            $n = (int)($row[DailyCounters::MEASURABLE_DISPLAY] ?? 0);
            $orders = (int)($row[PaidOutcomes::PAID] ?? 0);
            if ($n < self::MINIMUM || $orders < 0 || $orders > $n || !isset($row[PaidOutcomes::PAID])) {
                return null;
            }
            // Wilson score bounds for a single proportion at 95% confidence.
            $z = 1.96;
            $p = $orders / $n;
            $center = $p + $z ** 2 / (2 * $n);
            $half = $z * sqrt(($p * (1 - $p) + $z ** 2 / (4 * $n)) / $n);
            $scale = 1 + $z ** 2 / $n;
            $ranges[$variant] = [($center - $half) / $scale, ($center + $half) / $scale];
        }
        if ($ranges['control'][0] > $ranges['alternate'][1]) {
            return 'control';
        }
        return $ranges['alternate'][0] > $ranges['control'][1] ? 'alternate' : null;
    }
}
