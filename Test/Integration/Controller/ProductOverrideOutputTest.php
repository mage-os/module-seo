<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Integration\Controller;

use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\Config as ConfigFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractController;
use MageOS\Seo\Model\Category\ConfigRepository;
use MageOS\Seo\Model\Config;
use MageOS\Seo\Model\Product\OverrideRepository;
use MageOS\Seo\Test\Integration\Fixture\ProductAttribute as AttributeFixture;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A product's Field Value Overrides on its page: an override for one of the template's own fields is
 * built in the template's shape, not written over it as the raw value.
 *
 * The override row goes with the product: mageos_seo_product_override cascades on product delete,
 * which the fixture's revert does.
 *
 * @magentoAppArea frontend
 * @magentoDbIsolation disabled
 */
class ProductOverrideOutputTest extends AbstractController
{
    use ProductPageOutput;

    /**
     * Drop the overrides the repository memoised for the product the fixture removes.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Bootstrap::getObjectManager()->get(OverrideRepository::class)->_resetState();
        parent::tearDown();
    }

    /**
     * The docs' own example: a brand override gives a Brand node, with the field not switched on.
     *
     * @return void
     */
    #[DataFixture(ProductFixture::class, ['price' => 12.5], 'product')]
    public function testABrandOverrideIsABrandNode(): void
    {
        $productId = (int) DataFixtureStorageManager::getStorage()->get('product')->getId();
        Bootstrap::getObjectManager()->get(OverrideRepository::class)
            ->save($productId, 0, ['override_fields' => ['brand' => 'Makers Workshop']]);

        $node = $this->productNode($this->productPage('product'));

        $this->assertSame(['@type' => 'Brand', 'name' => 'Makers Workshop'], $node['brand'] ?? null);
    }

    /**
     * A dropdown is read by its option's label; a number in a text attribute is not looked up as an option.
     *
     * @return void
     */
    #[DataFixture(AttributeFixture::class, ['attribute_code' => 'pim_upc', 'frontend_input' => 'text'])]
    #[DataFixture(AttributeFixture::class, ['attribute_code' => 'zulu_select', 'options' => ['036000291452']], 'zulu')]
    #[DataFixture(CategoryFixture::class, as: 'category')]
    #[DataFixture(
        ProductFixture::class,
        ['price' => 12.5, 'pim_upc' => '987654321', 'category_ids' => ['$category.id$']],
        'product'
    )]
    #[ConfigFixture(Config::XML_SD_ADDITIONAL_GTIN_ATTRIBUTES, 'pim_upc,zulu_select', 'store', 'default')]
    public function testOnlyADropdownIsReadByItsLabel(): void
    {
        $storage = DataFixtureStorageManager::getStorage();
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(ConfigRepository::class)
            ->save((int) $storage->get('category')->getId(), ['enabled_fields' => ['gtin13']]);
        $options = $storage->get('zulu')->getSource()->getAllOptions(false);
        $objectManager->get(ProductAction::class)->updateAttributes(
            [(int) $storage->get('product')->getId()],
            ['zulu_select' => array_column($options, 'value', 'label')['036000291452']],
            0
        );
        $profiler = $objectManager->get(ResourceConnection::class)->getConnection()->getProfiler();
        $wasEnabled = $profiler->getEnabled();
        $profiler->clear();
        $profiler->setEnabled(true);

        try {
            $node = $this->productNode($this->productPage('product'));
            $lookups = array_filter(
                array_map(static fn ($query): string => $query->getQuery(), $profiler->getQueryProfiles() ?: []),
                static fn (string $sql): bool => str_contains($sql, 'eav_attribute_option_value')
            );
        } finally {
            $profiler->setEnabled($wasEnabled);
            $profiler->clear();
        }

        $this->assertSame('036000291452', $node['gtin12'] ?? null);
        $this->assertNotSame([], $lookups, 'The dropdown is looked up.');
        $this->assertSame([], array_values(array_filter(
            $lookups,
            static fn (string $sql): bool => str_contains($sql, '987654321')
        )));
    }

    /**
     * An invalid GTIN override counts as not set: the barcode is output when the category's GTIN field is on.
     *
     * One is of the barcode's length, the other under the template's own key.
     *
     * @dataProvider gtinFields
     * @param string[] $enabledFields
     * @param string|null $expected
     * @return void
     */
    #[DataProvider('gtinFields')]
    #[DataFixture(AttributeFixture::class, ['attribute_code' => 'upc', 'frontend_input' => 'text'])]
    #[DataFixture(CategoryFixture::class, as: 'category')]
    #[DataFixture(
        ProductFixture::class,
        ['price' => 12.5, 'upc' => '036000291452', 'category_ids' => ['$category.id$']],
        'product'
    )]
    public function testAnInvalidGtinOverrideCountsAsNotSet(array $enabledFields, ?string $expected): void
    {
        $storage = DataFixtureStorageManager::getStorage();
        Bootstrap::getObjectManager()->get(ConfigRepository::class)
            ->save((int) $storage->get('category')->getId(), ['enabled_fields' => $enabledFields]);
        Bootstrap::getObjectManager()->get(OverrideRepository::class)->save(
            (int) $storage->get('product')->getId(),
            0,
            ['override_fields' => ['gtin12' => '036000291453', 'gtin13' => 'INTERNAL-7']]
        );

        $node = $this->productNode($this->productPage('product'));

        $this->assertSame($expected, $node['gtin12'] ?? null);
        $this->assertArrayNotHasKey('gtin13', $node);
    }

    /**
     * @return array<string, array{string[], string|null}>
     */
    public static function gtinFields(): array
    {
        return ['field on' => [['gtin13'], '036000291452'], 'field off' => [['brand'], null]];
    }

    /**
     * The most specific level that sets a valid GTIN decides: category, then product, then store view.
     *
     * @dataProvider gtinLevels
     * @param array<string, string> $category
     * @param array<string, string> $allStores
     * @param array<string, string> $storeView
     * @param array<string, string> $expected
     * @return void
     */
    #[DataProvider('gtinLevels')]
    #[DataFixture(AttributeFixture::class, ['attribute_code' => 'upc', 'frontend_input' => 'text'])]
    #[DataFixture(CategoryFixture::class, as: 'category')]
    #[DataFixture(
        ProductFixture::class,
        ['price' => 12.5, 'upc' => '036000291452', 'category_ids' => ['$category.id$']],
        'product'
    )]
    public function testTheMostSpecificGtinOverrideWins(
        array $category,
        array $allStores,
        array $storeView,
        array $expected
    ): void {
        $storage   = DataFixtureStorageManager::getStorage();
        $productId = (int) $storage->get('product')->getId();
        $storeId   = (int) Bootstrap::getObjectManager()->get(StoreManagerInterface::class)->getStore()->getId();
        Bootstrap::getObjectManager()->get(ConfigRepository::class)->save(
            (int) $storage->get('category')->getId(),
            ['enabled_fields' => ['gtin13'], 'override_fields' => $category]
        );
        $overrides = Bootstrap::getObjectManager()->get(OverrideRepository::class);
        $overrides->save($productId, 0, ['override_fields' => $allStores]);
        $overrides->save($productId, $storeId, ['override_fields' => $storeView]);

        $node = $this->productNode($this->productPage('product'));

        $this->assertSame(
            $expected,
            array_intersect_key($node, array_flip(['gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14']))
        );
    }

    /**
     * @return array<string, array<int, array<string, string>>>
     */
    public static function gtinLevels(): array
    {
        $low    = '4006381333931';
        $high   = '5901234123457';
        $gtin14 = '10012345000017';

        return [
            'product over category, other key' => [['gtin13' => $low], ['gtin' => $high], [], ['gtin13' => $high]],
            'store view over category' => [['gtin13' => $low], [], ['gtin' => $high], ['gtin13' => $high]],
            'store view over all stores' => [[], ['gtin13' => $low], ['gtin' => $high], ['gtin13' => $high]],
            'the keys swapped' => [['gtin' => $low], ['gtin13' => $high], [], ['gtin13' => $high]],
            'another length' => [['gtin13' => $low], ['gtin14' => $gtin14], [], ['gtin14' => $gtin14]],
            'an invalid one is passed over' => [['gtin13' => $low], [], ['gtin13' => 'bad'], ['gtin13' => $low]],
            'an empty one clears it' => [['gtin13' => $low], ['gtin13' => ''], [], ['gtin12' => '036000291452']],
        ];
    }
}
