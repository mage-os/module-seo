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

    private const UPC = '036000291452';
    private const EAN = '4006381333931';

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
     * @param class-string<AbstractBuilder> $class
     * @param array<string, string> $attributes
     * @param string[] $additional The codes under "Additional GTIN Attributes"
     * @param array<string, string> $overrides
     * @return mixed[]
     */
    private function build(string $class, array $attributes, array $additional = [], array $overrides = []): array
    {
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
        $product->method('getData')->willReturnCallback(
            static fn (string $key): ?string => $attributes[$key] ?? null
        );

        $builder = new $class(
            $storeManager,
            $imageHelper,
            $seoConfig,
            $this->offerBuilder($storeManager, $this->schemaPrice(), $availability, new OfferEnricherPool()),
            new AggregateRatingResolver(),
            new GtinValidator()
        );

        return $builder->build($product, ['gtin13'], $overrides);
    }
}
