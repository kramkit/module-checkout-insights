<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Model\Config\Backend;

use KramKit\CheckoutInsights\Model\Settings;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ExperimentCode extends Value
{
    public function beforeSave()
    {
        if (!Settings::validCode((string)$this->getValue())) {
            throw new LocalizedException(__('Enter an experiment code with 1 to 32 lowercase letters, digits or hyphens, beginning with a letter or digit.'));
        }
        return parent::beforeSave();
    }
}
