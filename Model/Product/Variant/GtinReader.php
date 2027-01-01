<?php

declare(strict_types=1);

namespace MageOS\Seo\Model\Product\Variant;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Source\Table;
use MageOS\Seo\Model\Config;
use MageOS\Seo\Model\Product\GtinValidator;

/**
 * Reads the GTIN of each variant of a configurable product, in one load.
 *
 * Core's children carry only the attributes used in product listing, and a barcode attribute
 * rarely is, so the values are loaded here: one collection over the variants, selecting the GTIN
 * attributes the install has. A variant's GTIN is its first valid value among the attributes added
 * under "Additional GTIN Attributes", then ATTRIBUTE_CODES, in that order.
 */
class GtinReader
{
    /**
     * The standard attribute codes a product's or variant's GTIN is read from, first valid value wins.
     */
    public const ATTRIBUTE_CODES = ['gtin13', 'gtin12', 'gtin', 'barcode', 'ean', 'upc'];

    /**
     * @param EavConfig $eavConfig
     * @param Config $seoConfig
     * @param GtinValidator $gtinValidator
     */
    public function __construct(
        private readonly EavConfig     $eavConfig,
        private readonly Config        $seoConfig,
        private readonly GtinValidator $gtinValidator
    ) {
    }

    /**
     * The raw GTIN of each variant that has a valid one.
     *
     * @param ProductInterface $product The configurable product
     * @param ProductInterface[] $variants Its children to read
     * @return array<int, string> Variant ID => raw value
     */
    public function read(ProductInterface $product, array $variants): array
    {
        /** @var \Magento\Catalog\Model\Product $product */
        $type  = $product->getTypeInstance();
        $codes = array_values(array_filter(
            array_unique([
                ...$this->seoConfig->getAdditionalGtinAttributes((int) $product->getStoreId()),
                ...self::ATTRIBUTE_CODES,
            ]),
            fn (string $code): bool => $this->exists($code)
        ));
        $ids   = array_map(static fn (ProductInterface $variant): int => (int) $variant->getId(), $variants);
        if ($codes === [] || $ids === [] || !$type instanceof Configurable) {
            return [];
        }

        // Core's child collection: filtered to this product's children, and never read from the
        // flat catalog, which holds only the attributes used in listing.
        $collection = $type->getUsedProductCollection($product)
            ->addAttributeToSelect($codes)
            ->addIdFilter($ids)
            ->setStoreId((int) $product->getStoreId());

        /** @var Product[] $children */
        $children = [];
        foreach ($collection as $variant) {
            $children[] = $variant;
        }
        $labels = [];
        foreach ($codes as $code) {
            $labels[$code] = $this->labels($children, $code);
        }

        $gtins = [];
        foreach ($children as $variant) {
            foreach ($codes as $code) {
                $value = $this->value($variant, $code, $labels[$code]);
                if ($this->gtinValidator->resolveProperty($value) !== null) {
                    $gtins[(int) $variant->getId()] = $value;
                    break;
                }
            }
        }

        return $gtins;
    }

    /**
     * The attribute's value as the store shows it: the option's label for a dropdown, not its ID.
     *
     * The same value the product's own page reads (AbstractBuilder::attr()).
     *
     * @param Product $variant
     * @param string $code
     * @param array<int|string,string> $labels Option ID => label
     * @return string '' when it has none, or not a single value
     */
    private function value(Product $variant, string $code, array $labels): string
    {
        $value = $variant->getData($code);
        if (is_numeric($value)) {
            $value = $labels[(string) $value] ?? $value;
        }

        return \is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * The labels of the options the variants have, loaded together.
     *
     * Core's getAttributeText() queries the database for each variant.
     *
     * @param Product[] $variants
     * @param string $code
     * @return array<int|string, string> Option ID => label; empty when the attribute is not a dropdown
     */
    private function labels(array $variants, string $code): array
    {
        $ids = [];
        foreach ($variants as $variant) {
            $value = $variant->getData($code);
            if (is_numeric($value)) {
                $ids[(string) $value] = $value;
            }
        }
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $code);
        if ($ids === [] || !$attribute->usesSource()) {
            return [];
        }

        $source  = $attribute->getSource();
        $options = [];
        if ($source instanceof Table) {
            $options = array_column($source->getSpecificOptions(array_values($ids), false), 'label', 'value');
        } else {
            // A source of its own, which has its options in code.
            foreach (array_keys($ids) as $id) {
                $options[$id] = $source->getOptionText($id);
            }
        }

        return array_filter($options, static fn (mixed $label): bool => \is_string($label) && $label !== '');
    }

    /**
     * Whether the install has a product attribute with the code.
     *
     * @param string $code
     * @return bool
     */
    private function exists(string $code): bool
    {
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $code);

        return $attribute && $attribute->getId();
    }
}
