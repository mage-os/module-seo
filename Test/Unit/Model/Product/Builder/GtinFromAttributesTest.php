<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Model\Product\Builder;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\PriceInfoInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Seo\Model\Config;
use MageOS\Seo\Model\Product\AvailabilityResolver;
use MageOS\Seo\Model\Product\Builder\AbstractBuilder;
use MageOS\Seo\Model\Product\Builder\ApparelBuilder;
use MageOS\Seo\Model\Product\Builder\ArtAndCraftBuilder;
use MageOS\Seo\Model\Product\Builder\BookBuilder;
use MageOS\Seo\Model\Product\Builder\CosmeticsBuilder;
use MageOS\Seo\Model\Product\Builder\ElectronicsSimpleBuilder;
use MageOS\Seo\Model\Product\Builder\FoodBuilder;
use MageOS\Seo\Model\Product\Builder\GenericProductBuilder;
use MageOS\Seo\Model\Product\Builder\HealthProductBuilder;
use MageOS\Seo\Model\Product\Builder\HomeDecorBuilder;
use MageOS\Seo\Model\Product\Builder\JewelryBuilder;
use MageOS\Seo\Model\Product\Builder\LocalExperienceBuilder;
use MageOS\Seo\Model\Product\Builder\PetBuilder;
use MageOS\Seo\Model\Product\Builder\SoftwareBuilder;
use MageOS\Seo\Model\Product\Builder\StationeryBuilder;
use MageOS\Seo\Model\Product\Builder\ToolBuilder;
use MageOS\Seo\Model\Product\Builder\ToyBuilder;
use MageOS\Seo\Model\Product\GtinValidator;
use MageOS\Seo\Model\Product\OfferEnricher\Pool as OfferEnricherPool;
use MageOS\Seo\Model\Review\AggregateRatingResolver;
use MageOS\Seo\Test\Unit\Model\Price\SchemaPrices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every template reads the GTIN from the same attributes (#75).
 */
class GtinFromAttributesTest extends TestCase
{
    use SchemaPrices;
    use OfferBuilders;
    use ProductAttributes;

    private const UPC = '036000291452';
    private const EAN = '4006381333931';
    private const GTIN14 = '10012345000017';

    /** @var string[] The attributes whose option label was looked up */
    private array $labelLookups = [];

    /**
     * @return array<string, array{class-string<AbstractBuilder>}>
     */
    public static function templates(): array
    {
        $templates = [];
        foreach ([
            ApparelBuilder::class,
            ArtAndCraftBuilder::class,
            BookBuilder::class,
            CosmeticsBuilder::class,
            ElectronicsSimpleBuilder::class,
            FoodBuilder::class,
            GenericProductBuilder::class,
            HealthProductBuilder::class,
            HomeDecorBuilder::class,
            JewelryBuilder::class,
            LocalExperienceBuilder::class,
            PetBuilder::class,
            SoftwareBuilder::class,
            StationeryBuilder::class,
            ToolBuilder::class,
            ToyBuilder::class,
        ] as $class) {
            $templates[substr((string) strrchr($class, '\\'), 1)] = [$class];
        }

        return $templates;
    }

    /**
     * @dataProvider templates
     * @param class-string<AbstractBuilder> $class
     * @return void
     */
    #[DataProvider('templates')]
    public function testEveryTemplateReadsAUpcAttribute(string $class): void
    {
        $schema = $this->build($class, ['upc' => self::UPC]);

        $this->assertSame(self::UPC, $schema['gtin12'] ?? null);
        $this->assertArrayNotHasKey('gtin13', $schema);
    }

    /**
     * @dataProvider templates
     * @param class-string<AbstractBuilder> $class
     * @return void
     */
    #[DataProvider('templates')]
    public function testEveryTemplateReadsTheAdditionalAttributesFirst(string $class): void
    {
        $schema = $this->build($class, ['barcode' => self::EAN, 'c2c_upc' => self::UPC], ['c2c_upc']);

        $this->assertSame(self::UPC, $schema['gtin12'] ?? null);
        $this->assertArrayNotHasKey('gtin13', $schema);
    }

    /**
     * @dataProvider templates
     * @param class-string<AbstractBuilder> $class
     * @return void
     */
    #[DataProvider('templates')]
    public function testAnInvalidValueDoesNotHideAValidOne(string $class): void
    {
        $schema = $this->build($class, ['gtin13' => 'INTERNAL-7', 'barcode' => '12345', 'upc' => self::UPC]);

        $this->assertSame(self::UPC, $schema['gtin12'] ?? null);
    }

    /**
     * @dataProvider templates
     * @param class-string<AbstractBuilder> $class
     * @return void
     */
    #[DataProvider('templates')]
    public function testAnOverrideWinsOverTheAttributes(string $class): void
    {
        $schema = $this->build($class, ['upc' => self::UPC], [], ['gtin13' => self::EAN]);

        $this->assertSame(self::EAN, $schema['gtin13'] ?? null);
        $this->assertArrayNotHasKey('gtin12', $schema);
    }

    /**
     * @dataProvider templates
     * @param class-string<AbstractBuilder> $class
     * @return void
     */
    #[DataProvider('templates')]
    public function testAnOverrideOfAnotherLengthWinsOverTheAttributes(string $class): void
    {
        $schema = $this->build($class, ['upc' => self::UPC], [], ['gtin14' => self::GTIN14]);

        $this->assertSame(['gtin14' => self::GTIN14], $this->gtins($schema));
    }

    /**
     * @dataProvider templates
     * @param class-string<AbstractBuilder> $class
     * @return void
     */
    #[DataProvider('templates')]
    public function testAnInvalidOverrideLeavesTheAttributes(string $class): void
    {
        // Of another length, of the same length, and of the template's own field.
        $invalid = ['gtin14' => '10012345000018', 'gtin12' => '036000291453', 'gtin13' => 'INTERNAL-7'];
        foreach ($invalid as $key => $gtin) {
            $schema = $this->build($class, ['upc' => self::UPC], [], [$key => $gtin]);

            $this->assertSame(['gtin12' => self::UPC], $this->gtins($schema), $key);
        }
    }

    /**
     * @dataProvider templates
     * @param class-string<AbstractBuilder> $class
     * @return void
     */
    #[DataProvider('templates')]
    public function testAnEmptyOrNonScalarOverrideLeavesTheAttributes(string $class): void
    {
        foreach (['', null, [self::EAN]] as $value) {
            $schema = $this->build($class, ['upc' => self::UPC], [], ['gtin13' => $value]);

            $this->assertSame(['gtin12' => self::UPC], $this->gtins($schema));
        }
    }

    /**
     * @dataProvider templates
     * @param class-string<AbstractBuilder> $class
     * @return void
     */
    #[DataProvider('templates')]
    public function testPassesOverAnAttributeThatHoldsAnArray(string $class): void
    {
        $schema = $this->build(
            $class,
            ['media_gallery' => ['images' => []], 'upc' => self::UPC],
            ['media_gallery']
        );

        $this->assertSame(['gtin12' => self::UPC], $this->gtins($schema));
    }

    /**
     * Core would look a number in a text attribute up as an option ID, in the database.
     *
     * @return void
     */
    public function testLooksUpNoLabelForATextAttribute(): void
    {
        $schema = $this->build(
            GenericProductBuilder::class,
            ['pim_upc' => '123456', 'barcode' => '345678', 'upc' => self::UPC],
            ['pim_upc']
        );

        $this->assertSame(['gtin12' => self::UPC], $this->gtins($schema));
        $this->assertSame([], $this->labelLookups);
    }

    public function testReadsTheLabelOfADropdown(): void
    {
        $schema = $this->build(
            GenericProductBuilder::class,
            ['erp_select' => '41', 'upc' => self::UPC],
            ['erp_select'],
            [],
            ['gtin13'],
            ['erp_select' => [41 => self::EAN]]
        );

        $this->assertSame(['gtin13' => self::EAN], $this->gtins($schema));
        $this->assertSame(['erp_select'], $this->labelLookups);
    }

    public function testReadsTheValueOfADropdownWhoseOptionIsGone(): void
    {
        $schema = $this->build(
            GenericProductBuilder::class,
            ['erp_select' => '42', 'upc' => self::UPC],
            ['erp_select'],
            [],
            ['gtin13'],
            ['erp_select' => [41 => self::EAN]]
        );

        $this->assertSame(['gtin12' => self::UPC], $this->gtins($schema));
    }

    public function testReadsProductDataThatIsNotAnAttribute(): void
    {
        $schema = $this->build(
            GenericProductBuilder::class,
            ['upc' => self::UPC],
            [],
            [],
            ['gtin13'],
            [],
            ['upc']
        );

        $this->assertSame(['gtin12' => self::UPC], $this->gtins($schema));
        $this->assertSame([], $this->labelLookups);
    }

    public function testAnOverrideWinsOverTheGtinOfAnIsbnAttribute(): void
    {
        $schema = $this->build(
            BookBuilder::class,
            ['isbn' => self::EAN],
            [],
            ['gtin14' => self::GTIN14],
            ['isbn']
        );

        $this->assertSame(self::EAN, $schema['isbn'] ?? null);
        $this->assertSame(['gtin14' => self::GTIN14], $this->gtins($schema));
    }

    public function testTheGtinFieldsOverrideWinsOverTheGtinOfAnIsbnAttribute(): void
    {
        $schema = $this->build(
            BookBuilder::class,
            ['isbn' => self::EAN],
            [],
            ['gtin13' => self::UPC],
            ['isbn', 'gtin13']
        );

        $this->assertSame(self::EAN, $schema['isbn'] ?? null);
        $this->assertSame(['gtin12' => self::UPC], $this->gtins($schema));
    }

    public function testAGtinOverrideWinsOverTheGtinOfAnIsbnOverride(): void
    {
        foreach (['gtin13' => self::UPC, 'gtin14' => self::GTIN14] as $key => $gtin) {
            $schema = $this->build(
                BookBuilder::class,
                [],
                [],
                ['isbn' => self::EAN, $key => $gtin],
                ['isbn', 'gtin13']
            );

            $this->assertSame(self::EAN, $schema['isbn'] ?? null);
            $this->assertSame([$gtin], array_values($this->gtins($schema)));
        }
    }

    public function testAnInvalidOverrideLeavesTheGtinOfAnIsbnAttribute(): void
    {
        foreach (['gtin13', 'gtin14'] as $key) {
            $schema = $this->build(
                BookBuilder::class,
                ['isbn' => self::EAN],
                [],
                [$key => '4006381333932'],
                ['isbn', 'gtin13']
            );

            $this->assertSame(['gtin13' => self::EAN], $this->gtins($schema), $key);
        }
    }

    public function testTwoGtinOverridesAreBothOutput(): void
    {
        $schema = $this->build(
            GenericProductBuilder::class,
            ['upc' => self::UPC],
            [],
            ['gtin13' => self::EAN, 'gtin14' => self::GTIN14]
        );

        $this->assertSame(['gtin13' => self::EAN, 'gtin14' => self::GTIN14], $this->gtins($schema));
    }

    /**
     * @param mixed[] $schema
     * @return mixed[]
     */
    private function gtins(array $schema): array
    {
        return array_intersect_key($schema, array_flip(['gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14']));
    }

    /**
     * @param class-string<AbstractBuilder> $class
     * @param array<string, mixed> $attributes
     * @param string[] $additional The codes under "Additional GTIN Attributes"
     * @param array<string, mixed> $overrides
     * @param string[] $fields
     * @param array<string, array<int, string>> $options Dropdown code => option ID => label
     * @param string[] $missing The codes the install has no attribute for
     * @return mixed[]
     */
    private function build(
        string $class,
        array $attributes,
        array $additional = [],
        array $overrides = [],
        array $fields = ['gtin13'],
        array $options = [],
        array $missing = []
    ): array {
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $store        = $this->createStub(Store::class);
        $imageHelper  = $this->createStub(ImageHelper::class);
        $seoConfig    = $this->createStub(Config::class);
        $priceInfo    = $this->createStub(PriceInfoInterface::class);
        $finalPrice   = $this->createStub(PriceInterface::class);
        $availability = $this->createStub(AvailabilityResolver::class);
        $product      = $this->createStub(Product::class);

        $storeManager->method('getStore')->willReturn($store);
        $store->method('getBaseUrl')->willReturn('https://example.com/');
        $finalPrice->method('getValue')->willReturn(10.00);
        $finalPrice->method('getAmount')->willReturn($this->amount(10.00));
        $priceInfo->method('getPrice')->willReturn($finalPrice);
        $imageHelper->method('init')->willReturnSelf();
        $imageHelper->method('getUrl')->willReturn('');
        $availability->method('resolve')->willReturn(AvailabilityResolver::IN_STOCK);
        $seoConfig->method('getAdditionalGtinAttributes')->willReturn($additional);
        $product->method('getPriceInfo')->willReturn($priceInfo);
        $product->method('getName')->willReturn('Product');
        $product->method('getSku')->willReturn('SKU');
        $product->method('getId')->willReturn(1);
        $product->method('getProductUrl')->willReturn('https://example.com/product');
        $product->method('getMediaGalleryImages')->willReturn(null);
        $product->method('getResource')->willReturn($this->productAttributes(array_keys($options), $missing));
        $product->method('getAttributeText')->willReturnCallback(
            function (string $key) use ($attributes, $options): string|false {
                $this->labelLookups[] = $key;

                return $options[$key][(int) $attributes[$key]] ?? false;
            }
        );
        $product->method('getData')->willReturnCallback(
            static fn (string $key): mixed => $attributes[$key] ?? null
        );

        $builder = new $class(
            $storeManager,
            $imageHelper,
            $seoConfig,
            $this->offerBuilder($storeManager, $this->schemaPrice(), $availability, new OfferEnricherPool()),
            new AggregateRatingResolver(),
            new GtinValidator()
        );

        return $builder->build($product, $fields, $overrides);
    }
}
