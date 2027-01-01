<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Model\Product\Variant;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type\Simple;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable\Product\Collection;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Eav\Model\Entity\Attribute\Source\Table;
use MageOS\Seo\Model\Config;
use MageOS\Seo\Model\Product\GtinValidator;
use MageOS\Seo\Model\Product\Variant\GtinReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GtinReaderTest extends TestCase
{
    private const STORE_ID = 3;
    private const UPC = '036000291452';
    private const EAN = '4006381333931';

    /** @var string[] */
    private array $selected = [];

    /** @var int[] */
    private array $loadedIds = [];

    private int $lookups = 0;

    private bool $isTable = true;

    public function testReadsAUpcAttribute(): void
    {
        $this->assertSame([7 => self::UPC], $this->read(['upc'], [], [7 => ['upc' => self::UPC]]));
    }

    public function testReadsTheAdditionalAttributesFirst(): void
    {
        $gtins = $this->read(
            ['c2c_upc', 'barcode'],
            ['c2c_upc'],
            [7 => ['barcode' => self::EAN, 'c2c_upc' => self::UPC], 8 => ['barcode' => self::EAN]]
        );

        $this->assertSame([7 => self::UPC, 8 => self::EAN], $gtins);
        $this->assertSame(['c2c_upc', 'barcode'], $this->selected);
        $this->assertSame([7, 8], $this->loadedIds);
    }

    public function testAnInvalidValueDoesNotHideAValidOne(): void
    {
        $gtins = $this->read(
            ['barcode', 'upc'],
            [],
            [7 => ['barcode' => 'INTERNAL-7', 'upc' => ' ' . self::UPC . ' '], 8 => ['barcode' => '12345']]
        );

        $this->assertSame([7 => self::UPC], $gtins);
    }

    public function testReadsTheLabelOfADropdown(): void
    {
        $gtins = $this->read(
            ['erp_select', 'barcode'],
            ['erp_select'],
            [7 => ['erp_select' => '41', 'barcode' => self::EAN], 8 => ['erp_select' => '42', 'barcode' => self::EAN]],
            true,
            ['erp_select' => [41 => self::UPC]]
        );

        $this->assertSame([7 => self::UPC, 8 => self::EAN], $gtins);
    }

    /**
     * @dataProvider variantCounts
     */
    #[DataProvider('variantCounts')]
    public function testLoadsTheLabelsOfAllVariantsTogether(int $variants): void
    {
        $values = [];
        for ($id = 1; $id <= $variants; $id++) {
            $values[$id] = ['erp_select' => (string) (40 + $id % 5)];
        }

        $gtins = $this->read(['erp_select'], ['erp_select'], $values, true, ['erp_select' => [41 => self::UPC]]);

        $this->assertContains(self::UPC, $gtins);
        $this->assertSame(1, $this->lookups);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function variantCounts(): array
    {
        return ['a few' => [5], 'many' => [50]];
    }

    public function testReadsTheLabelOfASourceWithItsOptionsInCode(): void
    {
        $this->isTable = false;

        $gtins = $this->read(
            ['erp_select'],
            ['erp_select'],
            [7 => ['erp_select' => '41'], 8 => ['erp_select' => '42']],
            true,
            ['erp_select' => [41 => self::UPC]]
        );

        $this->assertSame([7 => self::UPC], $gtins);
    }

    public function testPassesOverAnAttributeThatHoldsAnArray(): void
    {
        $gtins = $this->read(
            ['media_gallery', 'upc'],
            ['media_gallery'],
            [7 => ['media_gallery' => ['images' => []], 'upc' => self::UPC]]
        );

        $this->assertSame([7 => self::UPC], $gtins);
    }

    public function testLoadsNothingWhenTheInstallHasNoGtinAttribute(): void
    {
        $this->assertSame([], $this->read([], ['c2c_upc'], [7 => ['c2c_upc' => self::UPC]], false));
    }

    public function testReadsNothingForAProductThatIsNotConfigurable(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeInstance')->willReturn($this->createStub(Simple::class));
        $eavConfig = $this->createStub(EavConfig::class);
        $attribute = $this->createStub(AbstractAttribute::class);
        $attribute->method('getId')->willReturn(1);
        $eavConfig->method('getAttribute')->willReturn($attribute);
        $reader = new GtinReader($eavConfig, $this->createStub(Config::class), new GtinValidator());

        $this->assertSame([], $reader->read($product, [$this->createStub(Product::class)]));
    }

    /**
     * @param string[] $installed The attribute codes the install has
     * @param string[] $additional The codes under "Additional GTIN Attributes"
     * @param array<int, array<string, mixed>> $values Variant ID => attribute values
     * @param bool $loads Whether the variants are expected to be loaded
     * @param array<string, array<int, string>> $options Dropdown code => option ID => label
     * @return array<int, string>
     */
    private function read(
        array $installed,
        array $additional,
        array $values,
        bool $loads = true,
        array $options = []
    ): array {
        $variants = [];
        foreach ($values as $id => $data) {
            $variant = $this->createStub(Product::class);
            // As the database returns it.
            $variant->method('getId')->willReturn((string) $id);
            $variant->method('getData')->willReturnCallback(
                static fn (string $key): mixed => $data[$key] ?? null
            );
            $variants[] = $variant;
        }

        $collection = $this->createMock(Collection::class);
        $collection->method('addAttributeToSelect')->willReturnCallback(
            function (array $codes) use ($collection): Collection {
                $this->selected = $codes;

                return $collection;
            }
        );
        $collection->method('addIdFilter')->willReturnCallback(
            function (array $ids) use ($collection): Collection {
                $this->loadedIds = $ids;

                return $collection;
            }
        );
        $collection->expects($loads ? $this->once() : $this->never())
            ->method('setStoreId')
            ->with($this->identicalTo(self::STORE_ID))
            ->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($variants));

        $type = $this->createMock(Configurable::class);
        $type->expects($loads ? $this->once() : $this->never())
            ->method('getUsedProductCollection')
            ->willReturn($collection);

        $product = $this->createStub(Product::class);
        $product->method('getTypeInstance')->willReturn($type);
        $product->method('getStoreId')->willReturn((string) self::STORE_ID);

        $eavConfig = $this->createStub(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturnCallback(
            function (string $entity, string $code) use ($installed, $options): AbstractAttribute {
                $attribute = $this->createStub(AbstractAttribute::class);
                $attribute->method('getId')->willReturn(\in_array($code, $installed, true) ? 1 : null);
                $attribute->method('usesSource')->willReturn(isset($options[$code]));
                $attribute->method('getSource')->willReturn($this->source($options[$code] ?? []));

                return $attribute;
            }
        );

        $seoConfig = $this->createMock(Config::class);
        $seoConfig->method('getAdditionalGtinAttributes')
            ->with($this->identicalTo(self::STORE_ID))
            ->willReturn($additional);

        return (new GtinReader($eavConfig, $seoConfig, new GtinValidator()))->read($product, $variants);
    }

    /**
     * A dropdown's source: with its options in the database, or in code.
     *
     * @param array<int, string> $options Option ID => label
     */
    private function source(array $options): AbstractSource
    {
        if (!$this->isTable) {
            $source = $this->createStub(AbstractSource::class);
            // False for an option that is gone, as core returns it.
            $source->method('getOptionText')->willReturnCallback(
                static fn (mixed $id): string|false => $options[(int) $id] ?? false
            );

            return $source;
        }
        $source = $this->createStub(Table::class);
        $source->method('getSpecificOptions')->willReturnCallback(function (array $ids) use ($options): array {
            $this->lookups++;
            $found = [];
            foreach (array_intersect_key($options, array_flip(array_map('intval', $ids))) as $id => $label) {
                $found[] = ['value' => (string) $id, 'label' => $label];
            }

            return $found;
        });

        return $source;
    }
}
