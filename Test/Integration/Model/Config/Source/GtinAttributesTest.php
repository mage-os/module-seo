<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Integration\Model\Config\Source;

use Magento\Catalog\Model\Product;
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
     * By name: `is_user_defined` is 0 for attributes of other modules too, and those are listed.
     *
     * @return void
     */
    public function testListsNoneOfMagentosOwnAttributes(): void
    {
        $codes = array_column(
            Bootstrap::getObjectManager()->create(GtinAttributes::class)->toOptionArray(),
            'value'
        );

        $this->assertSame([], array_values(array_intersect($codes, [
            'country_of_manufacture',
            'gift_message_available',
            'meta_title',
            'name',
            'page_layout',
            'price_view',
            'shipment_type',
            'sku',
            'status',
            'tax_class_id',
            'tier_price',
            'url_key',
            'visibility',
        ])));
    }
}
