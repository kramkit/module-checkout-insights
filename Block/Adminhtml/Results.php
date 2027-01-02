<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Block\Adminhtml;

use KramKit\Checkout\Model\Source\Layout;
use KramKit\CheckoutInsights\Model\DailyCounters;
use KramKit\CheckoutInsights\Model\LayoutSignal;
use KramKit\CheckoutInsights\Model\PaidOutcomes;
use KramKit\CheckoutInsights\Model\Settings;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Store\Model\StoreManagerInterface;

class Results extends Field
{
    private const REPORT_DAYS = 30;

    public function __construct(
        Context $context,
        private readonly Settings $settings,
        private readonly DailyCounters $counters,
        private readonly PaidOutcomes $purchases,
        private readonly StoreManagerInterface $stores,
        private readonly Layout $layouts,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element)
    {
        $code = (string)$this->getRequest()->getParam('store');
        try {
            $view = $code !== '' ? $this->stores->getStore($code) : null;
            if ($view === null && $this->stores->isSingleStoreMode()) {
                $view = $this->stores->getDefaultStoreView();
            }
        } catch (NoSuchEntityException) {
            $view = null;
        }
        $store = (int)($view ? $view->getId() : 0);
        if ($store < 1) {
            return $this->paragraph(__('Select a store view to see its layout comparison.'));
        }
        $comparison = $this->settings->comparison($store);
        if ($comparison === null) {
            return $this->paragraph(__('Save a valid experiment code and choose an alternate layout different from the configured layout.'));
        }
        $from = DailyCounters::firstDay(self::REPORT_DAYS);
        try {
            $results = $this->counters->totals($comparison, $from);
        } catch (\Throwable) {
            return $this->paragraph(__('Comparison results are temporarily unavailable.'));
        }
        $label = array_column($this->layouts->toOptionArray(), 'label', 'value');
        $control = $comparison['control_layout'];
        $alternate = $comparison['alternate_layout'];
        $controlRow = $results[$control] ?? [];
        $alternateRow = $results[$alternate] ?? [];
        try {
            $payment = $this->purchases->totals($comparison, $from);
            $controlRow[PaidOutcomes::PAID] = $payment['purchases'][$control] ?? 0;
            $alternateRow[PaidOutcomes::PAID] = $payment['purchases'][$alternate] ?? 0;
        } catch (\Throwable) {
            $payment = null;
        }

        $html = $this->paragraph(__('Experiment %1 · %2', $comparison['experiment_code'],
            $this->settings->enabled($store) ? __('Collecting') : __('Paused')));
        $html .= $this->paragraph(__('First checkout displays from %1 to %2 (UTC).', $from, gmdate('Y-m-d')));
        $html .= '<table class="data-grid"><thead><tr>';
        foreach ([__('Metric'), __('Control · %1', $label[$control]), __('Alternate · %1', $label[$alternate])] as $heading) {
            $html .= '<th scope="col" class="data-grid-th">' . $this->escapeHtml($heading) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        $metrics = [
            DailyCounters::DISPLAY => __('Checkout displays'),
            DailyCounters::REVIEW => __('Reviews shown'),
            DailyCounters::DIRECT => __('Direct order submissions'),
            DailyCounters::HOSTED => __('Hosted payment handoffs'),
        ];
        if ($payment !== null) {
            $metrics[DailyCounters::MEASURABLE_DISPLAY] = __('Checkout displays eligible for paid measurement');
            $metrics[PaidOutcomes::PAID] = __('Paid purchases');
        }
        foreach ($metrics as $metric => $title) {
            $html .= '<tr><th scope="row">' . $this->escapeHtml($title) . '</th>'
                . '<td>' . $this->escapeHtml($this->formatMetric($controlRow, $metric)) . '</td>'
                . '<td>' . $this->escapeHtml($this->formatMetric($alternateRow, $metric)) . '</td></tr>';
        }
        if ($payment !== null) {
            $html .= $this->revenueRows($payment['revenue'], $control, $alternate);
        }
        $html .= '</tbody></table>';
        if ($payment === null) {
            $html .= $this->paragraph(__('Paid purchases and gross paid revenue are temporarily unavailable.'));
        } else {
            $html .= $this->paragraph(__(
                'Paid conversion uses eligible checkout displays and includes payment confirmations received later. Gross paid revenue includes partial payments, taxes and delivery, before refunds.'
            ));
            $html .= $this->paidSignal($controlRow, $alternateRow, $label[$control], $label[$alternate]);
        }
        if ($this->settings->showReportMethodology($store)) {
            $html .= '<details><summary>' . $this->escapeHtml(__('How this comparison is calculated')) . '</summary>'
                . $this->paragraph(__(
                    'The report groups events by the cart’s first display date in UTC. Review, direct submission and hosted handoff rates use all recorded checkout displays.'
                ))
                . $this->paragraph(__(
                    'The report counts one paid purchase per cart that reaches a fully paid order with a positive total. It uses Magento’s paid invoices or the order’s recorded paid amount when it has no invoices. Each currency is reported separately.'
                ))
                . $this->paragraph(__(
                    'Paid measurement starts with eligible checkout displays recorded after the upgrade. Wilson intervals show uncertainty in each paid purchase rate. Recent checkouts may still be in progress.'
                ))
                . '</details>';
        }
        return $html . $this->paragraph(__('To adopt a layout, pause the experiment and save the desired layout under Optional customizations.'));
    }

    private function paidSignal(array $control, array $alternate, Phrase $controlLabel, Phrase $alternateLabel): string
    {
        $volume = min(
            (int)($control[DailyCounters::MEASURABLE_DISPLAY] ?? 0),
            (int)($alternate[DailyCounters::MEASURABLE_DISPLAY] ?? 0)
        );
        if ($volume < LayoutSignal::MINIMUM) {
            return $this->paragraph(__(
                'Collect at least %1 eligible checkout displays per layout before comparing paid purchase rates.',
                LayoutSignal::MINIMUM
            ));
        }
        $signal = LayoutSignal::leading($control, $alternate);
        if ($signal === null) {
            return $this->paragraph(__('No clear difference in paid purchase rates. Keep the current layout while gathering more data.'));
        }
        return $this->paragraph(__(
            '%1 has the higher paid purchase rate with separated 95% Wilson intervals. Give recent cohorts time to finish before changing the layout.',
            $signal === 'control' ? $controlLabel : $alternateLabel
        ));
    }

    private function revenueRows(array $rows, string $control, string $alternate): string
    {
        $revenue = [];
        $missingCurrency = false;
        foreach ($rows as $row) {
            $currency = (string)$row['currency'];
            if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
                $missingCurrency = true;
                continue;
            }
            $amount = (string)$row['amount'];
            $revenue[$currency][$row['layout']] = str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;
        }
        $html = '';
        foreach ($revenue as $currency => $amounts) {
            $html .= '<tr><th scope="row">' . $this->escapeHtml(__('Gross paid revenue (%1)', $currency)) . '</th>'
                . '<td>' . $this->escapeHtml($amounts[$control] ?? '0') . '</td>'
                . '<td>' . $this->escapeHtml($amounts[$alternate] ?? '0') . '</td></tr>';
        }
        if (!$revenue || $missingCurrency) {
            $message = $missingCurrency ? __('Currency unavailable for some payments') : __('No paid revenue recorded');
            $html .= '<tr><th scope="row">' . $this->escapeHtml(__('Gross paid revenue')) . '</th><td colspan="2">'
                . $this->escapeHtml($message) . '</td></tr>';
        }
        return $html;
    }

    private function formatMetric(array $row, string $metric): string
    {
        $count = (int)($row[$metric] ?? 0);
        if (in_array($metric, [DailyCounters::DISPLAY, DailyCounters::MEASURABLE_DISPLAY], true)) {
            return (string)$count;
        }
        $denominator = $metric === PaidOutcomes::PAID ? DailyCounters::MEASURABLE_DISPLAY : DailyCounters::DISPLAY;
        $base = (int)($row[$denominator] ?? 0);
        return $base > 0
            ? (string)__('%1 (%2%)', $count, number_format(100 * $count / $base, 1))
            : (string)__('%1 (rate unavailable)', $count);
    }

    private function paragraph(Phrase $text): string
    {
        return '<p>' . $this->escapeHtml($text) . '</p>';
    }
}
