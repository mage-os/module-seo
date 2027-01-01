<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Ui\DataProvider\Product\Form\Modifier;

use Magento\Framework\App\RequestInterface;
use MageOS\Seo\Model\Config\Source\RobotsMeta\ProductOverride;
use MageOS\Seo\Model\Product\OverrideRepository;
use MageOS\Seo\Ui\DataProvider\Product\Form\Modifier\SeoModifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SeoModifierTest extends TestCase
{
    /**
     * The fieldset must bind to the provider's "data" branch: product_form.xml has no form-level
     * dataScope, so an empty fieldset scope would put the fields outside the loaded and submitted
     * data. The field scopes are the POST keys the save observer reads.
     */
    public function testFieldsetBindsFieldsToTheFormDataBranch(): void
    {
        $meta = $this->modifier([])->modifyMeta([]);

        $fieldset = $meta['mageos_seo_advanced'];
        $this->assertSame('data', $fieldset['arguments']['data']['config']['dataScope']);
        $this->assertSame(
            'mageos_seo_override_fields',
            $fieldset['children']['mageos_seo_override_fields']['arguments']['data']['config']['dataScope']
        );
        $this->assertSame(
            'mageos_seo_robots_meta',
            $fieldset['children']['mageos_seo_robots_meta']['arguments']['data']['config']['dataScope']
        );
    }

    public function testKeepsExistingMeta(): void
    {
        $meta = $this->modifier([])->modifyMeta(['product-details' => ['children' => []]]);

        $this->assertArrayHasKey('product-details', $meta);
    }

    public function testAllStoreViewsShowsItsOwnValuesWithoutATick(): void
    {
        $modifier = $this->modifier(['id' => '42'], $this->stored([0 => [['color' => 'Blue'], 'NOINDEX,FOLLOW']]));

        $data = $modifier->modifyData([42 => ['product' => ['name' => 'Shirt']]]);

        $this->assertSame(['name' => 'Shirt'], $data[42]['product']);
        $this->assertSame('NOINDEX,FOLLOW', $data[42]['mageos_seo_robots_meta']);
        $this->assertSame(['color' => 'Blue'], json_decode($data[42]['mageos_seo_override_fields'], true));
        $this->assertArrayNotHasKey('use_default', $data[42]);
        foreach ($modifier->modifyMeta([])['mageos_seo_advanced']['children'] as $field) {
            $this->assertArrayNotHasKey('service', $field['arguments']['data']['config']);
            $this->assertArrayNotHasKey('disabled', $field['arguments']['data']['config']);
        }
    }

    /**
     * @dataProvider storeViewValues
     * @param array{mixed[], string|null} $storeView
     * @param mixed[] $shownFields
     * @param string $shownRobots
     * @param array<string, int> $ticks
     * @return void
     */
    #[DataProvider('storeViewValues')]
    public function testAStoreViewShowsItsOwnValueOrTheInheritedOneTicked(
        array $storeView,
        array $shownFields,
        string $shownRobots,
        array $ticks
    ): void {
        $repository = $this->stored([0 => [['gtin13' => '4006381333931'], 'NOINDEX,FOLLOW'], 3 => $storeView]);
        $modifier   = $this->modifier(['id' => '42', 'store' => '3'], $repository);

        $data = $modifier->modifyData([])[42];

        $this->assertSame($shownFields, json_decode($data['mageos_seo_override_fields'], true));
        $this->assertSame($shownRobots, $data['mageos_seo_robots_meta']);
        $this->assertSame($ticks, $data['use_default']);
        $fields = $modifier->modifyMeta([])['mageos_seo_advanced']['children'];
        foreach ($ticks as $name => $tick) {
            $config = $fields[$name]['arguments']['data']['config'];
            $this->assertSame((bool) $tick, $config['disabled']);
            $this->assertSame(['template' => 'ui/form/element/helper/service'], $config['service']);
        }
        $this->assertStringContainsString(
            'Keys you leave out keep their value from All Store Views.',
            $fields['mageos_seo_override_fields']['arguments']['data']['config']['notice']
        );
    }

    /**
     * @return array<string, array{array{mixed[], string|null}, mixed[], string, array<string, int>}>
     */
    public static function storeViewValues(): array
    {
        $inherited = ['gtin13' => '4006381333931'];
        $ticks     = static fn (int $fields, int $robots): array => [
            'mageos_seo_override_fields' => $fields,
            'mageos_seo_robots_meta'     => $robots,
        ];

        return [
            'nothing of its own' => [[[], null], $inherited, 'NOINDEX,FOLLOW', $ticks(1, 1)],
            'an invalid GTIN'    => [[['gtin13' => 'bad'], null], ['gtin13' => 'bad'], 'NOINDEX,FOLLOW', $ticks(0, 1)],
            'another key'        => [[['color' => 'Red'], null], ['color' => 'Red'], 'NOINDEX,FOLLOW', $ticks(0, 1)],
            'a cleared key'      => [[['gtin13' => ''], null], ['gtin13' => ''], 'NOINDEX,FOLLOW', $ticks(0, 1)],
            'robots'             => [[[], 'INDEX,FOLLOW'], $inherited, 'INDEX,FOLLOW', $ticks(1, 0)],
        ];
    }

    public function testLoadsEmptyValuesWhenNothingIsStored(): void
    {
        $data = $this->modifier(['id' => '42'], $this->stored([]))->modifyData([]);

        $this->assertSame('', $data[42]['mageos_seo_override_fields']);
        $this->assertSame('', $data[42]['mageos_seo_robots_meta']);
    }

    public function testLeavesDataAloneForANewProduct(): void
    {
        $repository = $this->createMock(OverrideRepository::class);
        $repository->expects($this->never())->method('getForScope');

        $data     = ['' => ['product' => []]];
        $modifier = $this->modifier(['store' => '3'], $repository);

        $this->assertSame($data, $modifier->modifyData($data));
        $modifier->modifyMeta([]);
    }

    /**
     * A repository holding the given rows.
     *
     * @param array<int, array{mixed[], string|null}> $rows Store ID => overrides and robots
     * @return OverrideRepository
     */
    private function stored(array $rows): OverrideRepository
    {
        $repository = $this->createStub(OverrideRepository::class);
        $repository->method('getForScope')->willReturnCallback(
            static fn (int $productId, int $storeId): array => [
                'override_fields' => $rows[$storeId][0] ?? [],
                'robots_meta'     => $rows[$storeId][1] ?? null,
            ]
        );

        return $repository;
    }

    /**
     * Build the modifier around a request carrying the given parameters.
     *
     * @param array<string, string> $params
     * @param OverrideRepository|null $repository
     * @return SeoModifier
     */
    private function modifier(array $params, ?OverrideRepository $repository = null): SeoModifier
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );
        $robotsMeta = $this->createStub(ProductOverride::class);
        $robotsMeta->method('toOptionArray')->willReturn([['value' => 'NOINDEX,FOLLOW', 'label' => 'NOINDEX, FOLLOW']]);

        return new SeoModifier(
            $request,
            $repository ?? $this->createStub(OverrideRepository::class),
            $robotsMeta
        );
    }
}
