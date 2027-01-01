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
        $collection->addFieldToFilter('is_user_defined', ['eq' => 1]);
        $collection->addFieldToFilter('frontend_input', ['in' => ['text', 'select']]);
        $collection->addFieldToFilter('attribute_code', ['nin' => GtinReader::ATTRIBUTE_CODES]);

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
