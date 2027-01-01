<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Observer\Adminhtml;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Message\ManagerInterface;
use MageOS\Seo\Model\Product\GtinValidator;
use MageOS\Seo\Model\Product\OverrideRepository;
use MageOS\Seo\Observer\Adminhtml\GtinOverrideWarning;
use MageOS\Seo\Observer\Adminhtml\SaveProductSeoOverrides;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SaveProductSeoOverridesTest extends TestCase
{
    public function testIgnoresEventWithoutAProduct(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->never())->method('save');

        $this->observer(['mageos_seo_robots_meta' => 'NOINDEX,FOLLOW'], '0', $repository)
            ->execute($this->eventFor(null));
    }

    public function testIgnoresProductWithoutAnId(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->never())->method('save');

        $this->observer(['mageos_seo_robots_meta' => 'NOINDEX,FOLLOW'], '0', $repository)
            ->execute($this->eventFor($this->product(0)));
    }

    public function testIgnoresRequestsWithoutTheSeoFieldset(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->never())->method('save');

        $this->observer(['product' => ['name' => 'Shirt']], '0', $repository)
            ->execute($this->eventFor($this->product(42)));
    }

    public function testSavesOverridesAndRobotsForTheStoreViewInTheRequest(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->once())->method('save')->with(
            42,
            3,
            ['override_fields' => ['gtin13' => '0123456789012'], 'robots_meta' => 'NOINDEX,FOLLOW']
        );
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($this->never())->method('addWarningMessage');

        $this->observer(
            [
                'mageos_seo_override_fields' => '{"gtin13":"0123456789012"}',
                'mageos_seo_robots_meta'     => 'NOINDEX,FOLLOW',
            ],
            '3',
            $repository,
            $messages
        )->execute($this->eventFor($this->product(42)));
    }

    /**
     * The form posts the inherited values along with the ticks.
     *
     * @dataProvider useDefaultTicks
     * @param string $store
     * @param mixed $ticks
     * @param mixed[] $saved
     * @return void
     */
    #[DataProvider('useDefaultTicks')]
    public function testATickedUseDefaultValueStoresNothing(string $store, mixed $ticks, array $saved): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->once())->method('save')->with(42, (int) $store, $saved);

        $this->observer(
            [
                'mageos_seo_override_fields' => '{"color":"Red"}',
                'mageos_seo_robots_meta'     => 'NOINDEX,FOLLOW',
                'use_default'                => $ticks,
            ],
            $store,
            $repository
        )->execute($this->eventFor($this->product(42)));
    }

    /**
     * @return array<string, array{string, mixed, mixed[]}>
     */
    public static function useDefaultTicks(): array
    {
        $fields = ['color' => 'Red'];
        $robots = 'NOINDEX,FOLLOW';
        $ticks  = static fn (string $fields, string $robots): array => [
            'mageos_seo_override_fields' => $fields,
            'mageos_seo_robots_meta'     => $robots,
            'name'                       => '1',
        ];

        return [
            'both'            => ['3', $ticks('1', '1'), ['override_fields' => null, 'robots_meta' => null]],
            'the overrides'   => ['3', $ticks('1', '0'), ['override_fields' => null, 'robots_meta' => $robots]],
            'robots'          => ['3', $ticks('0', '1'), ['override_fields' => $fields, 'robots_meta' => null]],
            'neither'         => ['3', $ticks('0', '0'), ['override_fields' => $fields, 'robots_meta' => $robots]],
            'not an array'    => ['3', '', ['override_fields' => $fields, 'robots_meta' => $robots]],
            'All Store Views' => ['0', $ticks('1', '1'), ['override_fields' => $fields, 'robots_meta' => $robots]],
        ];
    }

    public function testATickedInvalidGtinGivesNoWarning(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($this->never())->method('addWarningMessage');

        $this->observer(
            [
                'mageos_seo_override_fields' => '{"gtin13":"bad"}',
                'use_default'                => ['mageos_seo_override_fields' => '1'],
            ],
            '3',
            null,
            $messages
        )->execute($this->eventFor($this->product(42)));
    }

    public function testEmptyValuesClearOverridesAndRobotsMeta(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->once())->method('save')
            ->with(42, 0, ['override_fields' => [], 'robots_meta' => null]);

        $this->observer(['mageos_seo_override_fields' => '', 'mageos_seo_robots_meta' => ''], '0', $repository)
            ->execute($this->eventFor($this->product(42)));
    }

    public function testNegativeStoreParameterFallsBackToDefaultScope(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->once())->method('save')
            ->with(42, 0, ['robots_meta' => 'INDEX,FOLLOW']);

        $this->observer(['mageos_seo_robots_meta' => 'INDEX,FOLLOW'], '-5', $repository)
            ->execute($this->eventFor($this->product(42)));
    }

    public function testInvalidOverrideJsonIsAWarningAndOtherFieldsAreStillSaved(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->once())->method('save')
            ->with(42, 0, ['robots_meta' => 'NOINDEX,FOLLOW']);
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($this->once())->method('addWarningMessage')
            ->with('SEO override fields were not saved: the value is not valid JSON.');
        $messages->expects($this->never())->method('addErrorMessage');

        $this->observer(
            ['mageos_seo_override_fields' => '{nope', 'mageos_seo_robots_meta' => 'NOINDEX,FOLLOW'],
            '0',
            $repository,
            $messages
        )->execute($this->eventFor($this->product(42)));
    }

    public function testInvalidOverrideJsonAloneSavesNothing(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->never())->method('save');
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($this->once())->method('addWarningMessage');

        $this->observer(['mageos_seo_override_fields' => '{nope'], '0', $repository, $messages)
            ->execute($this->eventFor($this->product(42)));
    }

    public function testRepositoryFailureIsLoggedAndReportedAsAWarning(): void
    {
        $repository = $this->createStub(OverrideRepository::class);
        $repository->method('save')->willThrowException(new \RuntimeException('db down'));
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($this->once())->method('addWarningMessage')
            ->with('The product was saved, but its SEO overrides could not be saved.');
        $messages->expects($this->never())->method('addErrorMessage');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with($this->stringContains('db down'));

        $this->observer(['mageos_seo_robots_meta' => 'NOINDEX,FOLLOW'], '0', $repository, $messages, $logger)
            ->execute($this->eventFor($this->product(42)));
    }

    /**
     * Build the observer around a request carrying the given POST data and store parameter.
     *
     * Collaborators a test does not pass are stubs.
     *
     * @param array<string, mixed> $post
     * @param string $storeParam
     * @param OverrideRepository|null $repository
     * @param ManagerInterface|null $messages
     * @param LoggerInterface|null $logger
     * @return SaveProductSeoOverrides
     */
    private function observer(
        array $post,
        string $storeParam,
        ?OverrideRepository $repository = null,
        ?ManagerInterface $messages = null,
        ?LoggerInterface $logger = null
    ): SaveProductSeoOverrides {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getPostValue')->willReturn($post);
        $request->method('getParam')->willReturnMap([['store', 0, $storeParam]]);

        $messages ??= $this->createStub(ManagerInterface::class);

        return new SaveProductSeoOverrides(
            $request,
            $repository ?? $this->createStub(OverrideRepository::class),
            $messages,
            $logger ?? $this->createStub(LoggerInterface::class),
            new GtinOverrideWarning(new GtinValidator(), $messages)
        );
    }

    /**
     * @param int $id
     * @return ProductInterface
     */
    private function product(int $id): ProductInterface
    {
        $product = $this->createStub(ProductInterface::class);
        $product->method('getId')->willReturn($id);

        return $product;
    }

    /**
     * @param ProductInterface|null $product
     * @return Observer
     */
    private function eventFor(?ProductInterface $product): Observer
    {
        return new Observer(['event' => new Event(['product' => $product])]);
    }
}
