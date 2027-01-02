<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

class DailyCounters
{
    private const TABLE = 'kramkit_checkout_insights_daily';
    public const DISPLAY = 'displays';
    public const MEASURABLE_DISPLAY = 'measurable_displays';
    public const REVIEW = 'reviews';
    public const DIRECT = 'direct_submissions';
    public const HOSTED = 'hosted_handoffs';
    private const EVENTS = [self::DISPLAY, self::REVIEW, self::DIRECT, self::HOSTED];
    public const RETENTION_DAYS = 90;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function increment(array $dimensions, string $event): void
    {
        if (!in_array($event, self::EVENTS, true)) {
            throw new \InvalidArgumentException('Unknown checkout experiment counter.');
        }
        $db = $this->resource->getConnection();
        $increments = [$event => 1];
        if ($event === self::DISPLAY) {
            $increments[self::MEASURABLE_DISPLAY] = 1;
        }
        $updates = [];
        foreach ($increments as $metric => $value) {
            $column = $db->quoteIdentifier($metric);
            $updates[$metric] = new Expression("LEAST($column + $value, 4294967295)");
        }
        $db->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            $dimensions + $increments,
            $updates
        );
    }

    public function totals(array $comparison, string $from): array
    {
        $db = $this->resource->getConnection();
        $columns = ['layout'];
        foreach ([...self::EVENTS, self::MEASURABLE_DISPLAY] as $metric) {
            $columns[$metric] = new Expression('SUM(' . $db->quoteIdentifier($metric) . ')');
        }
        $query = $db->select()->from($this->resource->getTableName(self::TABLE), $columns)
            ->where('cohort_date >= ?', $from)
            ->group('layout');
        foreach ($comparison as $dimension => $value) {
            $query->where($db->quoteIdentifier($dimension) . ' = ?', $value);
        }
        return $db->fetchAssoc($query);
    }

    public function prune(): void
    {
        $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['cohort_date < ?' => self::firstDay(self::RETENTION_DAYS)]
        );
    }

    public static function firstDay(int $days): string
    {
        return gmdate('Y-m-d', time() - ($days - 1) * 86400);
    }
}
