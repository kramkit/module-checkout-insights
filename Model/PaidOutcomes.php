<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;

class PaidOutcomes
{
    private const TABLE = 'kramkit_checkout_insights_payment';
    private const CONNECTION = 'sales';
    public const PAID = 'paid_purchases';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function track(int $quoteId, array $dimensions, string $startedAt): void
    {
        $db = $this->resource->getConnection(self::CONNECTION);
        $db->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE, self::CONNECTION),
            $dimensions + ['quote_id' => $quoteId, 'started_at' => $startedAt],
            ['quote_id']
        );
    }

    public function totals(array $comparison, string $from): array
    {
        $db = $this->resource->getConnection(self::CONNECTION);
        $paidInvoices = $db->select()->from(
            ['invoice' => $this->resource->getTableName('sales_invoice', self::CONNECTION)],
            [new Expression('SUM(CASE WHEN invoice.state = ' . Invoice::STATE_PAID . ' THEN invoice.grand_total ELSE 0 END)')]
        )->where('invoice.order_id = purchase.entity_id');
        // Where invoices exist, use their paid state. Some providers record payment only on the order.
        $amount = new Expression('COALESCE((' . $paidInvoices . '), purchase.total_paid, 0)');
        $orders = $db->select()->from(
            ['assignment' => $this->resource->getTableName(self::TABLE, self::CONNECTION)],
            ['layout', 'quote_id']
        )->joinInner(
            ['purchase' => $this->resource->getTableName('sales_order', self::CONNECTION)],
            'purchase.quote_id = assignment.quote_id AND purchase.store_id = assignment.store_id'
            . ' AND purchase.created_at >= assignment.started_at',
            ['currency' => 'order_currency_code', 'grand_total', 'paid_amount' => $amount]
        )->where('assignment.cohort_date >= ?', $from)
            ->where('purchase.grand_total > 0')
            ->where('purchase.state NOT IN (?)', [Order::STATE_CANCELED, Order::STATE_PAYMENT_REVIEW]);
        foreach ($comparison as $dimension => $value) {
            $orders->where($db->quoteIdentifier('assignment.' . $dimension) . ' = ?', $value);
        }

        $purchases = $db->select()->from(['paid_order' => $orders], [
            'layout',
            self::PAID => new Expression('COUNT(DISTINCT paid_order.quote_id)'),
        ])->where('paid_order.paid_amount >= paid_order.grand_total')->group('layout');
        $revenue = $db->select()->from(['paid_order' => $orders], [
            'layout',
            'currency',
            'amount' => new Expression('SUM(paid_order.paid_amount)'),
        ])->where('paid_order.paid_amount > 0')->group(['layout', 'currency'])->order('currency');

        return ['purchases' => $db->fetchPairs($purchases), 'revenue' => $db->fetchAll($revenue)];
    }

    public function prune(): void
    {
        $this->resource->getConnection(self::CONNECTION)->delete(
            $this->resource->getTableName(self::TABLE, self::CONNECTION),
            ['cohort_date < ?' => DailyCounters::firstDay(DailyCounters::RETENTION_DAYS)]
        );
    }
}
