<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Model;

use Magento\Checkout\Model\Session;
use Magento\Quote\Model\Quote;

class Experiment
{
    private const SESSION_KEY = 'kramkit_checkout_insights';

    public function __construct(
        private readonly Settings $settings,
        private readonly Session $session,
        private readonly DailyCounters $counters,
        private readonly PaidOutcomes $purchases
    ) {
    }

    public function assign(Quote $quote, string $control): ?array
    {
        $store = (int)$quote->getStoreId();
        $quoteId = (int)$quote->getId();
        if ($store < 1 || $quoteId < 1 || !$this->settings->enabled($store)) {
            return null;
        }
        $comparison = $this->settings->comparison($store, $control);
        if ($comparison === null) {
            return null;
        }
        $key = $store . ':' . $quoteId;
        $assignments = $this->assignments();
        if (!isset($assignments[$key])) {
            $assignments[$key] = [
                'comparison' => $comparison,
                'dimensions' => $comparison + [
                    'cohort_date' => gmdate('Y-m-d'),
                    'layout' => random_int(0, 1) === 0 ? $control : $comparison['alternate_layout'],
                ],
                'events' => [],
            ];
            $assignments = array_slice($assignments, -16, null, true);
            $this->session->setData(self::SESSION_KEY, $assignments);
        }
        $assignment = $assignments[$key];
        return $assignment['comparison'] === $comparison ? $assignment['dimensions'] : null;
    }

    public function rendered(Quote $quote, bool $review): void
    {
        $this->record($quote, DailyCounters::DISPLAY);
        if ($review) {
            $this->record($quote, DailyCounters::REVIEW);
        }
    }

    public function placed(Quote $quote, bool $hosted, string $startedAt): void
    {
        $store = (int)$quote->getStoreId();
        if ($store < 1 || !$this->settings->enabled($store)) {
            return;
        }
        $quoteId = (int)$quote->getId();
        $assignment = $this->assignments()[$store . ':' . $quoteId] ?? null;
        if ($assignment && $assignment['comparison'] === $this->settings->comparison($store)) {
            try {
                if (($assignment['payment_measurable'] ?? false)
                    && $assignment['dimensions']['cohort_date'] >= DailyCounters::firstDay(DailyCounters::RETENTION_DAYS)
                ) {
                    $this->purchases->track($quoteId, $assignment['dimensions'], $startedAt);
                }
            } finally {
                $this->record($quote, $hosted ? DailyCounters::HOSTED : DailyCounters::DIRECT);
            }
        }
    }

    private function record(Quote $quote, string $event): void
    {
        $key = (int)$quote->getStoreId() . ':' . (int)$quote->getId();
        $assignments = $this->assignments();
        $assignment = $assignments[$key] ?? null;
        if (!$assignment || isset($assignment['events'][$event])
            || $assignment['dimensions']['cohort_date'] < DailyCounters::firstDay(DailyCounters::RETENTION_DAYS)
            || ($event !== DailyCounters::DISPLAY && !($assignment['events'][DailyCounters::DISPLAY] ?? false))
        ) {
            return;
        }

        // Set the attempt marker before the write to avoid a double count after a lost response.
        $assignments[$key]['events'][$event] = false;
        $this->session->setData(self::SESSION_KEY, $assignments);
        $this->counters->increment($assignment['dimensions'], $event);
        if ($event === DailyCounters::DISPLAY) {
            $assignments[$key]['events'][$event] = true;
            $assignments[$key]['payment_measurable'] = true;
            $this->session->setData(self::SESSION_KEY, $assignments);
        }
    }

    private function assignments(): array
    {
        return (array)$this->session->getData(self::SESSION_KEY);
    }
}
