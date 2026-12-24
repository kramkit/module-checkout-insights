<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Block\Adminhtml;

use KramKit\Checkout\Model\Source\Layout;
use KramKit\CheckoutInsights\Model\DailyCounters;
use KramKit\CheckoutInsights\Model\Settings;
use KramKit\CheckoutInsights\Model\LayoutSignal;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class Results extends Field
{
    private const REPORT_DAYS = 30;

    public function __construct(
        Context $context,
        private readonly Settings $settings,
        private readonly DailyCounters $counters,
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

        $html = $this->paragraph(__('Experiment %1 · %2', $comparison['experiment_code'],
            $this->settings->enabled($store) ? __('Collecting') : __('Paused')));
        $html .= $this->paragraph(__('First checkout displays from %1 to %2 (UTC). Each rate uses the corresponding layout’s display count.', $from, gmdate('Y-m-d')));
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
        foreach ($metrics as $metric => $title) {
            $html .= '<tr><th scope="row">' . $this->escapeHtml($title) . '</th>'
                . '<td>' . $this->escapeHtml($this->formatMetric($controlRow, $metric)) . '</td>'
                . '<td>' . $this->escapeHtml($this->formatMetric($alternateRow, $metric)) . '</td></tr>';
        }
        $html .= '</tbody></table>';
        $html .= $this->paragraph(__('Hosted handoffs measure redirects to a payment flow. Payment confirmation and revenue metrics are unavailable.'));
        if ($this->settings->showReportMethodology($store)) {
            $html .= '<details><summary>' . $this->escapeHtml(__('How this comparison is calculated')) . '</summary>'
                . $this->paragraph(__(
                    'The report counts the first occurrence of each event by cart. It groups them by layout assignment date in UTC.'
                ))
                . $this->paragraph(__(
                    'Wilson intervals show uncertainty in each direct order rate. Recent checkouts may still be in progress.'
                ))
                . '</details>';
        }
        $volume = min((int)($controlRow[DailyCounters::DISPLAY] ?? 0), (int)($alternateRow[DailyCounters::DISPLAY] ?? 0));
        $signal = LayoutSignal::leading($controlRow, $alternateRow);
        if ($volume < LayoutSignal::MINIMUM) {
            $hint = __('Collect at least %1 checkout displays per layout before comparing rates.', LayoutSignal::MINIMUM);
        } elseif (!empty($controlRow[DailyCounters::HOSTED]) || !empty($alternateRow[DailyCounters::HOSTED])) {
            $hint = __('Compare confirmed payments with your provider. Handoffs prevent a direct-order recommendation.');
        } elseif ($signal === null) {
            $hint = __('No clear difference in direct order rates. Keep the current layout while gathering more data.');
        } else {
            $hint = __(
                '%1 has the higher direct order rate with separated 95% Wilson intervals. Check mature cohorts and order quality before changing the layout.',
                $label[$signal === 'control' ? $control : $alternate]
            );
        }
        $html .= $this->paragraph($hint);
        return $html . $this->paragraph(__('To adopt a layout, pause the experiment and save the desired layout under Optional customizations.'));
    }

    private function formatMetric(array $row, string $metric): string
    {
        $count = (int)($row[$metric] ?? 0);
        if ($metric === DailyCounters::DISPLAY) {
            return (string)$count;
        }
        $base = (int)($row[DailyCounters::DISPLAY] ?? 0);
        return $base > 0
            ? (string)__('%1 (%2%)', $count, number_format(100 * $count / $base, 1))
            : (string)__('%1 (rate unavailable)', $count);
    }

    private function paragraph(\Magento\Framework\Phrase $text): string
    {
        return '<p>' . $this->escapeHtml($text) . '</p>';
    }
}
