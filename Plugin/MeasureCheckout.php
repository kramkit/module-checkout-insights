<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Plugin;

use KramKit\Checkout\Block\Checkout;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\Payment;
use KramKit\Checkout\Model\Renderer;
use KramKit\CheckoutInsights\Model\Experiment;
use Magento\Framework\Controller\Result\Raw;
use Magento\Quote\Model\Quote;

class MeasureCheckout
{
    private ?Quote $quote = null;
    private ?string $layout = null;
    private bool $review = false;

    public function __construct(private readonly Experiment $experiment)
    {
    }

    public function aroundRender(Renderer $subject, callable $proceed, Quote $quote, array $state = []): Raw
    {
        $previous = [$this->quote, $this->layout, $this->review];
        [$this->quote, $this->layout, $this->review] = [$quote, null, false];
        try {
            $result = $proceed($quote, $state);
            if ($this->layout !== null) {
                try {
                    $this->experiment->rendered($quote, $this->review);
                } catch (\Throwable) {
                    // Insights failures cannot interrupt checkout.
                }
            }
            return $result;
        } finally {
            [$this->quote, $this->layout, $this->review] = $previous;
        }
    }

    public function afterLayout(Config $subject, string $result): string
    {
        if ($this->quote !== null) {
            try {
                $this->layout = $this->experiment->assign($this->quote, $result)['layout'] ?? null;
            } catch (\Throwable) {
                $this->layout = null;
            }
        }
        return $this->layout ?? $result;
    }

    public function afterPart(Checkout $subject, string $result, string $name): string
    {
        if ($this->quote !== null && $name === 'review' && $result !== '') {
            $this->review = true;
        }
        return $result;
    }

    public function aroundPlace(
        Payment $subject,
        callable $proceed,
        Quote $quote,
        array $accepted,
        string $poNumber,
        array $extras
    ): ?array {
        $startedAt = gmdate('Y-m-d H:i:s');
        $result = $proceed($quote, $accepted, $poNumber, $extras);
        try {
            $this->experiment->placed($quote, $result !== null, $startedAt);
        } catch (\Throwable) {
            // A successful submission or handoff must be returned even if the counter fails.
        }
        return $result;
    }
}
