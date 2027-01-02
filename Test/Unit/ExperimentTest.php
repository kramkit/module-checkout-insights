<?php
declare(strict_types=1);

namespace KramKit\CheckoutInsights\Test\Unit;

use KramKit\Checkout\Block\Checkout;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\Payment;
use KramKit\Checkout\Model\Renderer;
use KramKit\CheckoutInsights\Model\DailyCounters;
use KramKit\CheckoutInsights\Model\Experiment;
use KramKit\CheckoutInsights\Model\PaidOutcomes;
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
    private const STARTED = '2027-01-01 12:00:00';
    private bool $enabled = false;
    private string $alternate = 'guided';
    private string $code = 'layout-test';
    private bool $dbFailed = false;
    private bool $attributionFailed = false;
    private array $writes = [];
    private array $attribution = [];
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
        $purchases = $this->createStub(PaidOutcomes::class);
        $purchases->method('track')->willReturnCallback(function (int $quoteId, array $dimensions, string $started): void {
            $this->attribution[] = [$quoteId, $dimensions, $started];
            if ($this->attributionFailed) {
                throw new \RuntimeException('Payment attribution unavailable.');
            }
        });
        $this->experiment = new Experiment(new Settings($scope), $session, $counters, $purchases);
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

    public function testPreparedWalletCountsAsAHandoffForDisplayedQuotes(): void
    {
        $this->enabled = true;
        $quote = $this->quote();
        $dimensions = $this->experiment->assign($quote, 'adaptive');
        $this->experiment->rendered($quote, false);
        $observer = new \KramKit\CheckoutInsights\Observer\WalletPrepared($this->experiment);
        $observer->execute(new \Magento\Framework\Event\Observer(['quote' => $quote]));
        self::assertSame([[$dimensions, DailyCounters::DISPLAY], [$dimensions, DailyCounters::HOSTED]], $this->writes);
        self::assertSame(102, $this->attribution[0][0]);
        self::assertSame($dimensions, $this->attribution[0][1]);
    }

    public function testStickyAssignmentAndIndependentOutcomeCounts(): void
    {
        $this->enabled = true;
        $quote = $this->quote();
        $dimensions = $this->experiment->assign($quote, 'adaptive');
        self::assertContains($dimensions['layout'], ['adaptive', 'guided']);
        self::assertSame($dimensions, $this->experiment->assign($quote, 'adaptive'));
        $this->experiment->placed($quote, true, self::STARTED);
        self::assertSame([], $this->attribution);
        $this->experiment->rendered($quote, false);
        $this->experiment->rendered($quote, true);
        $this->experiment->rendered($quote, true);
        $this->experiment->placed($quote, true, self::STARTED);
        $this->experiment->placed($quote, true, self::STARTED);
        $this->experiment->placed($quote, false, self::STARTED);
        $this->experiment->placed($quote, false, self::STARTED);
        self::assertSame(array_fill(0, 4, [102, $dimensions, self::STARTED]), $this->attribution);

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
        $this->experiment->placed($quote, true, self::STARTED);
        $this->enabled = true;
        $this->code = 'layout-test-2';
        $this->experiment->placed($quote, false, self::STARTED);
        self::assertSame([], $this->attribution);

        self::assertNull($this->experiment->assign($quote, 'adaptive'));
        self::assertSame('layout-test-2', $this->experiment->assign($this->quote(1, 103), 'adaptive')['experiment_code']);
        self::assertSame([DailyCounters::DISPLAY, DailyCounters::REVIEW], array_column($this->writes, 1));
    }

    public function testExistingDisplayFromBeforeUpgradeDoesNotEnterPaidCohort(): void
    {
        $this->enabled = true;
        $quote = $this->quote();
        $dimensions = $this->experiment->assign($quote, 'adaptive');
        $this->storage->setData('kramkit_checkout_insights', [
            '1:102' => [
                'dimensions' => $dimensions,
                'comparison' => array_intersect_key(
                    $dimensions,
                    array_flip(['store_id', 'experiment_code', 'control_layout', 'alternate_layout'])
                ),
                'events' => [DailyCounters::DISPLAY => true],
            ],
        ]);
        $this->experiment->rendered($quote, false);
        $this->experiment->placed($quote, false, self::STARTED);

        self::assertSame([], $this->attribution);
        self::assertSame([DailyCounters::DIRECT], array_column($this->writes, 1));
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
        $this->attributionFailed = true;
        $redirect = ['route' => 'payment/checkout/start', 'params' => []];
        $payment = $this->createStub(Payment::class);
        self::assertSame($redirect, $plugin->aroundPlace($payment, static fn () => $redirect, $quote, [], '', []));
        $this->dbFailed = true;
        self::assertNull($plugin->aroundPlace($payment, static fn () => null, $quote, [], '', []));

        $newQuote = $this->quote(1, 104);
        self::assertSame($raw, $plugin->aroundRender($renderer, $render, $newQuote));
        self::assertSame($raw, $plugin->aroundRender($renderer, $render, $newQuote));
        self::assertSame('adaptive', $plugin->afterLayout($config, 'adaptive'));
        self::assertSame([
            DailyCounters::DISPLAY, DailyCounters::REVIEW, DailyCounters::HOSTED,
            DailyCounters::DIRECT, DailyCounters::DISPLAY,
        ], array_column($this->writes, 1));
    }

    public function testPaymentFailureIsNotTracked(): void
    {
        $this->enabled = true;
        $quote = $this->quote();
        $this->experiment->assign($quote, 'adaptive');
        $this->experiment->rendered($quote, false);
        $plugin = new MeasureCheckout($this->experiment);
        $error = new \RuntimeException('Placement failed.');

        try {
            $plugin->aroundPlace(
                $this->createStub(Payment::class),
                static fn () => throw $error,
                $quote,
                [],
                '',
                []
            );
            self::fail('Expected the original placement exception.');
        } catch (\RuntimeException $caught) {
            self::assertSame($error, $caught);
        }

        self::assertSame([], $this->attribution);
        self::assertSame([DailyCounters::DISPLAY], array_column($this->writes, 1));
    }

    private function quote(int $store = 1, int $id = 102): Quote
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn($store);
        $quote->method('getId')->willReturn($id);
        return $quote;
    }
}
