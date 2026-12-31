<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Model\Product\Variant;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type\Simple;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable\Product\Collection;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use MageOS\Seo\Model\Config;
use MageOS\Seo\Model\Product\GtinValidator;
use MageOS\Seo\Model\Product\Variant\GtinReader;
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
     * @param array<int, array<string, string>> $values Variant ID => attribute values
     * @param bool $loads Whether the variants are expected to be loaded
     * @return array<int, string>
     */
    private function read(array $installed, array $additional, array $values, bool $loads = true): array
    {
        $variants = [];
        foreach ($values as $id => $data) {
            $variant = $this->createStub(Product::class);
            // As the database returns it.
            $variant->method('getId')->willReturn((string) $id);
            $variant->method('getData')->willReturnCallback(
                static fn (string $key): ?string => $data[$key] ?? null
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
            function (string $entity, string $code) use ($installed): AbstractAttribute {
                $attribute = $this->createStub(AbstractAttribute::class);
                $attribute->method('getId')->willReturn(\in_array($code, $installed, true) ? 1 : null);

                return $attribute;
            }
        );

        $seoConfig = $this->createMock(Config::class);
        $seoConfig->method('getAdditionalGtinAttributes')
            ->with($this->identicalTo(self::STORE_ID))
            ->willReturn($additional);

        return (new GtinReader($eavConfig, $seoConfig, new GtinValidator()))->read($product, $variants);
    }
}
