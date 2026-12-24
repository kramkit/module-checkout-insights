<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Settings
{
    private const PREFIX = 'kramkit_checkout/insights/';
    private const LAYOUTS = ['adaptive', 'guided', 'continuous'];

    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function enabled(int $store): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'enabled', ScopeInterface::SCOPE_STORE, $store);
    }

    public function showReportMethodology(int $store): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'show_report_methodology', ScopeInterface::SCOPE_STORE, $store);
    }

    public function comparison(int $store, ?string $control = null): ?array
    {
        $scope = ScopeInterface::SCOPE_STORE;
        if ($control === null) {
            $saved = (string)$this->config->getValue('kramkit_checkout/general/layout', $scope, $store);
            $control = in_array($saved, self::LAYOUTS, true) ? $saved : 'adaptive';
        }
        $alternate = (string)$this->config->getValue(self::PREFIX . 'alternate_layout', $scope, $store);
        $code = (string)$this->config->getValue(self::PREFIX . 'experiment_code', $scope, $store);
        if (!self::validCode($code) || !in_array($control, self::LAYOUTS, true)
            || !in_array($alternate, self::LAYOUTS, true) || $control === $alternate
        ) {
            return null;
        }
        return [
            'store_id' => $store,
            'experiment_code' => $code,
            'control_layout' => $control,
            'alternate_layout' => $alternate,
        ];
    }

    public static function validCode(string $code): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/D', $code) === 1;
    }
}
