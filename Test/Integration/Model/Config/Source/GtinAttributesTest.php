<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Integration\Model\Config\Source;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Eav\Setup\EavSetup;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\Seo\Model\Config\Source\GtinAttributes;
use MageOS\Seo\Test\Integration\Fixture\ProductAttribute as AttributeFixture;
use PHPUnit\Framework\TestCase;

/**
 * @magentoDbIsolation enabled
 */
class GtinAttributesTest extends TestCase
{
    /**
     * @return void
     */
    #[
        DataFixture(
            AttributeFixture::class,
            ['attribute_code' => 'erp_upc', 'frontend_label' => 'ERP UPC', 'frontend_input' => 'text']
        ),
        DataFixture(AttributeFixture::class, ['attribute_code' => 'erp_select', 'frontend_label' => 'ERP Select']),
        DataFixture(AttributeFixture::class, ['attribute_code' => 'erpa_upc', 'frontend_input' => 'text']),
        DataFixture(AttributeFixture::class, ['attribute_code' => 'barcode', 'frontend_input' => 'text'])
    ]
    public function testListsTheStoresOwnTextAndDropdownAttributes(): void
    {
        $options = array_column(
            Bootstrap::getObjectManager()->create(GtinAttributes::class)->toOptionArray(),
            'label',
            'value'
        );

        $this->assertSame('ERP UPC (erp_upc)', $options['erp_upc'] ?? null);
        $this->assertSame('ERP Select (erp_select)', $options['erp_select'] ?? null);
        $sorted = array_keys($options);
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, array_keys($options), 'The list has the order the codes are read in.');
        foreach (['barcode', 'sku', 'name', 'media_gallery', 'description', 'status'] as $code) {
            $this->assertArrayNotHasKey($code, $options);
        }
    }

    /**
     * `EavSetup::addAttribute()` leaves `is_user_defined` at 0 unless it is told otherwise.
     *
     * @return void
     */
    public function testListsAnAttributeAnotherModuleCreated(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->create(EavSetup::class)->addAttribute(
            Product::ENTITY,
            'pim_upc',
            ['type' => 'varchar', 'input' => 'text', 'label' => 'PIM UPC']
        );

        $codes = array_column($objectManager->create(GtinAttributes::class)->toOptionArray(), 'value');

        $this->assertContains('pim_upc', $codes);
    }

    /**
     * @return void
     */
    public function testListsNoneOfMagentosOwnAttributes(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $collection = $objectManager->create(CollectionFactory::class)->create();
        $collection->addFieldToFilter('is_user_defined', ['eq' => 0]);

        $this->assertSame([], array_values(array_intersect(
            array_column($objectManager->create(GtinAttributes::class)->toOptionArray(), 'value'),
            $collection->getColumnValues('attribute_code')
        )));
    }
}
