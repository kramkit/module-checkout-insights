<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Model\Source;

use KramKit\Checkout\Model\Source\Layout;

class AlternateLayout extends Layout
{
    public function toOptionArray(): array
    {
        return [['value' => '', 'label' => __('Please select a layout')], ...parent::toOptionArray()];
    }
}
