<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

class DailyCounters
{
    private const TABLE = 'kramkit_checkout_insights_daily';
    public const DISPLAY = 'displays';
    public const REVIEW = 'reviews';
    public const DIRECT = 'direct_submissions';
    public const HOSTED = 'hosted_handoffs';
    public const METRICS = [self::DISPLAY, self::REVIEW, self::DIRECT, self::HOSTED];
    public const RETENTION_DAYS = 90;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function increment(array $dimensions, string $event): void
    {
        if (!in_array($event, self::METRICS, true)) {
            throw new \InvalidArgumentException('Unknown checkout experiment counter.');
        }
        $db = $this->resource->getConnection();
        $column = $db->quoteIdentifier($event);
        $db->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            $dimensions + [$event => 1],
            [$event => new Expression("LEAST($column + 1, 4294967295)")]
        );
    }

    public function totals(array $comparison, string $from): array
    {
        $db = $this->resource->getConnection();
        $columns = ['layout'];
        foreach (self::METRICS as $metric) {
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
