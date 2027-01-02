<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Observer;

use KramKit\CheckoutInsights\Model\Experiment;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;

class WalletPrepared implements ObserverInterface
{
    public function __construct(private readonly Experiment $experiment)
    {
    }

    public function execute(Observer $observer): void
    {
        $quote = $observer->getData('quote');
        if ($quote instanceof Quote) {
            $this->experiment->placed($quote, true, gmdate('Y-m-d H:i:s'));
        }
    }
}
