<?php

declare(strict_types=1);

namespace MageOS\Seo\Model\Config\Source;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;
use MageOS\Seo\Model\Product\Variant\GtinReader;

/**
 * The store's own product attributes that can hold a barcode: text fields and dropdowns.
 *
 * Magento's own attributes are left out, as none is a barcode, and so are the codes GtinReader
 * reads anyway.
 */
class GtinAttributes implements OptionSourceInterface
{
    /**
     * Magento's own text and dropdown attributes; none of them is a barcode.
     *
     * By code: `is_user_defined` is also 0 for an attribute another module created without setting it.
     */
    private const CORE_ATTRIBUTES = [
        'category_ids',
        'country_of_manufacture',
        'custom_design',
        'custom_layout',
        'custom_layout_update_file',
        'gift_message_available',
        'has_options',
        'image_label',
        'links_title',
        'meta_title',
        'msrp_display_actual_price_type',
        'name',
        'old_id',
        'options_container',
        'page_layout',
        'price_type',
        'price_view',
        'quantity_and_stock_status',
        'required_options',
        'samples_title',
        'shipment_type',
        'sku',
        'sku_type',
        'small_image_label',
        'status',
        'tax_class_id',
        'thumbnail_label',
        'tier_price',
        'url_key',
        'url_path',
        'visibility',
        'weight_type',
    ];

    /**
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * The attributes by code, as code => "Label (code)" options.
     *
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('frontend_input', ['in' => ['text', 'select']]);
        $collection->addFieldToFilter(
            'attribute_code',
            ['nin' => [...self::CORE_ATTRIBUTES, ...GtinReader::ATTRIBUTE_CODES]]
        );

        $options = [];
        foreach ($collection as $attribute) {
            $code           = (string) $attribute->getAttributeCode();
            $options[$code] = [
                'value' => $code,
                'label' => \sprintf('%s (%s)', $attribute->getDefaultFrontendLabel() ?: $code, $code),
            ];
        }

        // In the order Config::getAdditionalGtinAttributes() reads them; the database sorts "_" differently.
        ksort($options, SORT_STRING);

        return array_values($options);
    }
}
