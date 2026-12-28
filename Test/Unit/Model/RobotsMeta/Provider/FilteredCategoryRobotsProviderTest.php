<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Model\RobotsMeta\Provider;

use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Catalog\Model\Layer\State;
use MageOS\Seo\Model\Config;
use MageOS\Seo\Model\RobotsMeta\DirectiveComposer;
use MageOS\Seo\Model\RobotsMeta\Provider\CatalogPaginationRobotsProvider;
use MageOS\Seo\Model\RobotsMeta\Provider\CategoryRobotsProvider;
use MageOS\Seo\Model\RobotsMeta\Provider\FilteredCategoryRobotsProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FilteredCategoryRobotsProviderTest extends TestCase
{
    /**
     * A filtered page keeps every restriction of the page without filters, and the filtered value
     * can add more; it never relaxes one.
     *
     * @dataProvider filteredPages
     * @param string|null $category The category's directive: its own, inherited or the default
     * @param string|null $paginated The pagination provider's value; null on page 1 or when it is off
     * @param string $filtered The Filtered Pages Robots setting
     * @param string $expected
     * @return void
     */
    #[DataProvider('filteredPages')]
    public function testAFilteredPageKeepsTheRestrictionsOfTheUnfilteredOne(
        ?string $category,
        ?string $paginated,
        string $filtered,
        string $expected
    ): void {
        $this->assertSame(
            $expected,
            $this->provider($this->config(true, $filtered), $this->layer(1), $category, $paginated)->getRobots(1)
        );
    }

    /**
     * @return array<string, array{0: string|null, 1: string|null, 2: string, 3: string}>
     */
    public static function filteredPages(): array
    {
        return [
            'no directive on the category'       => [null, null, 'NOINDEX,FOLLOW', 'NOINDEX,FOLLOW'],
            'the filtered value adds NOINDEX'    => ['INDEX,FOLLOW', null, 'NOINDEX,FOLLOW', 'NOINDEX,FOLLOW'],
            'a NOINDEX category stays NOINDEX'   => ['NOINDEX,FOLLOW', null, 'INDEX,FOLLOW', 'NOINDEX,FOLLOW'],
            'NOFOLLOW is kept and NOINDEX added' => ['INDEX,NOFOLLOW', null, 'NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW'],
            'the pagination value is kept too'   => [
                'INDEX,FOLLOW',
                'INDEX,FOLLOW,noarchive',
                'NOINDEX,FOLLOW',
                'NOINDEX,FOLLOW,noarchive',
            ],
        ];
    }

    /**
     * @return void
     */
    public function testWithNoFilterAppliedItHasNoOpinion(): void
    {
        $this->assertNull($this->provider($this->config(true, 'NOINDEX,FOLLOW'), $this->layer(0))->getRobots(1));
    }

    /**
     * Off is the default: the layer is not even read.
     *
     * @return void
     */
    public function testDisabledItHasNoOpinion(): void
    {
        $layerResolver = $this->createMock(LayerResolver::class);
        $layerResolver->expects($this->never())->method('get');

        $this->assertNull($this->provider($this->config(false, 'NOINDEX,FOLLOW'), $layerResolver)->getRobots(1));
    }

    /**
     * "Use Magento Default" leaves the page to the other providers.
     *
     * @return void
     */
    public function testWithNoValueItHasNoOpinion(): void
    {
        $this->assertNull($this->provider($this->config(true, ''), $this->layer(1))->getRobots(1));
    }

    /**
     * @return void
     */
    public function testItRunsOnCategoryPagesAfterThePaginationProvider(): void
    {
        $provider = $this->provider($this->config(true, 'NOINDEX,FOLLOW'), $this->layer(1));

        $this->assertSame(['catalog_category_view'], $provider->getHandles());
        $this->assertSame(300, $provider->getSortOrder());
    }

    /**
     * The provider under test.
     *
     * @param Config $config
     * @param LayerResolver $layerResolver
     * @param string|null $category
     * @param string|null $paginated
     * @return FilteredCategoryRobotsProvider
     */
    private function provider(
        Config $config,
        LayerResolver $layerResolver,
        ?string $category = null,
        ?string $paginated = null
    ): FilteredCategoryRobotsProvider {
        $categoryRobots = $this->createStub(CategoryRobotsProvider::class);
        $categoryRobots->method('getRobots')->willReturn($category);
        $paginationRobots = $this->createStub(CatalogPaginationRobotsProvider::class);
        $paginationRobots->method('getRobots')->willReturn($paginated);

        return new FilteredCategoryRobotsProvider(
            $layerResolver,
            $config,
            $categoryRobots,
            $paginationRobots,
            new DirectiveComposer()
        );
    }

    /**
     * The settings, read for store view 1.
     *
     * @param bool $enabled
     * @param string $robots
     * @return Config
     */
    private function config(bool $enabled, string $robots): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('isFilteredRobotsEnabled')->willReturnMap([[1, $enabled]]);
        $config->method('getRobotsFiltered')->willReturnMap([[1, $robots]]);

        return $config;
    }

    /**
     * A layer with this many filters applied.
     *
     * @param int $filters
     * @return LayerResolver
     */
    private function layer(int $filters): LayerResolver
    {
        $items = [];
        for ($i = 0; $i < $filters; $i++) {
            $items[] = $this->createStub(Item::class);
        }
        $state = $this->createStub(State::class);
        $state->method('getFilters')->willReturn($items);
        $layer = $this->createStub(Layer::class);
        $layer->method('getState')->willReturn($state);
        $resolver = $this->createStub(LayerResolver::class);
        $resolver->method('get')->willReturn($layer);

        return $resolver;
    }
}
