<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Model\Product\Builder;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;

/**
 * The product attributes of a builder test: text, unless they are named as a dropdown.
 */
trait ProductAttributes
{
    /**
     * @param string[] $dropdowns The codes of the dropdown attributes
     * @param string[] $missing The codes the install has no attribute for
     * @return ProductResource
     */
    private function productAttributes(array $dropdowns = [], array $missing = []): ProductResource
    {
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getAttribute')->willReturnCallback(
            function (string $code) use ($dropdowns, $missing): AbstractAttribute|false {
                if (\in_array($code, $missing, true)) {
                    return false;
                }
                $attribute = $this->createStub(AbstractAttribute::class);
                $attribute->method('usesSource')->willReturn(\in_array($code, $dropdowns, true));

                return $attribute;
            }
        );

        return $resource;
    }
}
