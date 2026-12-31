<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Integration\Controller;

use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\Cache\Manager as CacheManager;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractController;
use MageOS\Seo\Model\Category\ConfigRepository as CategoryConfigRepository;

/**
 * Override Robots on Filtered Pages applies once a layered navigation filter is, and only then.
 *
 * The filter used is the category one (?cat=), which needs no filterable attribute.
 *
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 * @magentoDbIsolation disabled
 */
#[
    DataFixture(CategoryFixture::class, ['name' => 'Filter Robots Parent', 'is_anchor' => 1], 'parent'),
    DataFixture(CategoryFixture::class, ['name' => 'Filter Robots Child', 'parent_id' => '$parent.id$'], 'child'),
    DataFixture(ProductFixture::class, ['category_ids' => ['$child.id$']], 'product')
]
class CategoryFilterRobotsOutputTest extends AbstractController
{
    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Bootstrap::getObjectManager()->get(CacheManager::class)->clean(['full_page']);
    }

    /**
     * @magentoConfigFixture current_store mageos_seo_general/robots_meta/filtered_enabled 1
     * @return void
     */
    public function testAFilteredPageIsNoindex(): void
    {
        $this->assertSame('NOINDEX,FOLLOW', $this->robotsOf(['cat' => $this->id('child')]));
    }

    /**
     * @magentoConfigFixture current_store mageos_seo_general/robots_meta/filtered_enabled 1
     * @return void
     */
    public function testACategorysOwnNofollowIsKept(): void
    {
        Bootstrap::getObjectManager()->get(CategoryConfigRepository::class)
            ->save($this->id('parent'), ['robots_meta' => 'INDEX,NOFOLLOW'], 0);

        $this->assertSame('NOINDEX,NOFOLLOW', $this->robotsOf(['cat' => $this->id('child')]));
    }

    /**
     * Campaign parameters, sorting and paging are not filters.
     *
     * @magentoConfigFixture current_store mageos_seo_general/robots_meta/filtered_enabled 1
     * @return void
     */
    public function testOtherParametersAreNotFilters(): void
    {
        $this->assertSame(
            'INDEX,FOLLOW',
            $this->robotsOf(['utm_source' => 'newsletter', 'product_list_order' => 'name', 'p' => 1])
        );
    }

    /**
     * @return void
     */
    public function testItIsOffByDefault(): void
    {
        $this->assertSame('INDEX,FOLLOW', $this->robotsOf(['cat' => $this->id('child')]));
    }

    /**
     * Render the parent category with these URL parameters and return its robots meta content.
     *
     * @param array<string,int|string> $query
     * @return string
     */
    private function robotsOf(array $query): string
    {
        $this->getRequest()->setQueryValue($query);
        $this->dispatch('catalog/category/view/id/' . $this->id('parent'));
        $body = (string) $this->getResponse()->getBody();

        return preg_match('#<meta name="robots" content="([^"]*)"#', $body, $match) === 1 ? $match[1] : '';
    }

    /**
     * The ID of an entity created by a data fixture.
     *
     * @param string $name
     * @return int
     */
    private function id(string $name): int
    {
        return (int) DataFixtureStorageManager::getStorage()->get($name)->getId();
    }
}
