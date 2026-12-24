<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Test\Unit;

use KramKit\Checkout\Block\Checkout;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\Payment;
use KramKit\Checkout\Model\Renderer;
use KramKit\CheckoutInsights\Model\DailyCounters;
use KramKit\CheckoutInsights\Model\Experiment;
use KramKit\CheckoutInsights\Model\Settings;
use KramKit\CheckoutInsights\Plugin\MeasureCheckout;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\DataObject;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

class ExperimentTest extends TestCase
{
    private bool $enabled = false;
    private string $alternate = 'guided';
    private string $code = 'layout-test';
    private bool $dbFailed = false;
    private array $writes = [];
    private DataObject $storage;
    private Experiment $experiment;

    protected function setUp(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(fn (string $path, string $type, int $store): bool
            => $type === ScopeInterface::SCOPE_STORE && $store === 1 && $this->enabled);
        $scope->method('getValue')->willReturnCallback(fn (string $path) => match (basename($path)) {
            'layout' => 'adaptive',
            'alternate_layout' => $this->alternate,
            'experiment_code' => $this->code,
            default => null,
        });

        $this->storage = new DataObject();
        $session = $this->createStub(Session::class);
        $session->method('getData')->willReturnCallback(fn (string $key) => $this->storage->getData($key));
        $session->method('__call')->willReturnCallback(fn (string $method, array $args) => $this->storage->$method(...$args));

        $counters = $this->createStub(DailyCounters::class);
        $counters->method('increment')->willReturnCallback(function (array $dimensions, string $event): void {
            $this->writes[] = [$dimensions, $event];
            if ($this->dbFailed) {
                throw new \RuntimeException('Counter store unavailable.');
            }
        });
        $this->experiment = new Experiment(new Settings($scope), $session, $counters);
    }

    public function testDisabledStoreAndInvalidAlternateLeaveSessionUntouched(): void
    {
        self::assertNull($this->experiment->assign($this->quote(), 'adaptive'));
        $this->enabled = true;
        self::assertNull($this->experiment->assign($this->quote(2), 'adaptive'));
        $this->alternate = 'adaptive';
        self::assertNull($this->experiment->assign($this->quote(), 'adaptive'));
        $this->alternate = 'unsupported';
        self::assertNull($this->experiment->assign($this->quote(), 'adaptive'));
        self::assertSame([], $this->storage->getData());
        self::assertSame([], $this->writes);
    }

    public function testStickyAssignmentAndIndependentOutcomeCounts(): void
    {
        $this->enabled = true;
        $quote = $this->quote();
        $dimensions = $this->experiment->assign($quote, 'adaptive');
        self::assertContains($dimensions['layout'], ['adaptive', 'guided']);
        self::assertSame($dimensions, $this->experiment->assign($quote, 'adaptive'));
        $this->experiment->placed($quote, true);
        $this->experiment->rendered($quote, false);
        $this->experiment->rendered($quote, true);
        $this->experiment->rendered($quote, true);
        $this->experiment->placed($quote, true);
        $this->experiment->placed($quote, true);
        $this->experiment->placed($quote, false);
        $this->experiment->placed($quote, false);

        self::assertSame([
            [$dimensions, DailyCounters::DISPLAY],
            [$dimensions, DailyCounters::REVIEW],
            [$dimensions, DailyCounters::HOSTED],
            [$dimensions, DailyCounters::DIRECT],
        ], $this->writes);
        self::assertSame(
            ['store_id', 'experiment_code', 'control_layout', 'alternate_layout', 'cohort_date', 'layout'],
            array_keys($dimensions)
        );
    }

    public function testChangedComparisonDoesNotReassignAnExistingQuoteOrCountItsOutcome(): void
    {
        $this->enabled = true;
        $quote = $this->quote();
        $this->experiment->assign($quote, 'adaptive');
        $this->experiment->rendered($quote, true);
        $this->enabled = false;
        $this->experiment->placed($quote, true);
        $this->enabled = true;
        $this->code = 'layout-test-2';
        $this->experiment->placed($quote, false);

        self::assertNull($this->experiment->assign($quote, 'adaptive'));
        self::assertSame('layout-test-2', $this->experiment->assign($this->quote(1, 103), 'adaptive')['experiment_code']);
        self::assertSame([DailyCounters::DISPLAY, DailyCounters::REVIEW], array_column($this->writes, 1));
    }

    public function testRenderAndPaymentReturnOriginalResultsWhenCounterFails(): void
    {
        $this->enabled = true;
        $plugin = new MeasureCheckout($this->experiment);
        $config = $this->createStub(Config::class);
        $renderer = $this->createStub(Renderer::class);
        $raw = $this->createStub(Raw::class);
        $quote = $this->quote();
        $block = $this->createStub(Checkout::class);
        $render = function () use ($plugin, $config, $block, $raw): Raw {
            self::assertContains($plugin->afterLayout($config, 'adaptive'), ['adaptive', 'guided']);
            self::assertSame('<section>Review</section>', $plugin->afterPart($block, '<section>Review</section>', 'review'));
            return $raw;
        };

        self::assertSame($raw, $plugin->aroundRender($renderer, $render, $quote));
        $this->dbFailed = true;
        $redirect = ['route' => 'payment/checkout/start', 'params' => []];
        $payment = $this->createStub(Payment::class);
        self::assertSame($redirect, $plugin->afterPlace($payment, $redirect, $quote));
        self::assertNull($plugin->afterPlace($payment, null, $quote));

        $newQuote = $this->quote(1, 104);
        self::assertSame($raw, $plugin->aroundRender($renderer, $render, $newQuote));
        self::assertSame($raw, $plugin->aroundRender($renderer, $render, $newQuote));
        self::assertSame('adaptive', $plugin->afterLayout($config, 'adaptive'));
        self::assertSame([
            DailyCounters::DISPLAY, DailyCounters::REVIEW, DailyCounters::HOSTED,
            DailyCounters::DIRECT, DailyCounters::DISPLAY,
        ], array_column($this->writes, 1));
    }

    private function quote(int $store = 1, int $id = 102): Quote
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn($store);
        $quote->method('getId')->willReturn($id);
        return $quote;
    }
}
