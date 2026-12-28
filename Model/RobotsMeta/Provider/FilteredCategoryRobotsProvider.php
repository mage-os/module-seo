<?php

declare(strict_types=1);

namespace MageOS\Seo\Model\RobotsMeta\Provider;

use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use MageOS\Seo\Api\RobotsMetaProviderInterface;
use MageOS\Seo\Model\Config;
use MageOS\Seo\Model\RobotsMeta\DirectiveComposer;

/**
 * Robots meta for category listing pages with layered navigation filters applied.
 *
 * Opt-in (disabled by default): when enabled, a filtered category page receives a dedicated robots
 * value (commonly NOINDEX,FOLLOW), so the many filter combinations of a category stay out of the
 * index. Returns null when no filter is applied (and when disabled) so the other providers decide.
 *
 * The filters are read from the layer's state, which layered navigation fills while the layout is
 * built, and not from the URL: campaign parameters (utm_source, gclid), sorting and paging are not
 * filters, and no list of parameters has to be kept.
 *
 * As on paginated pages, it can only add restrictions. Runs at a higher sortOrder than
 * CatalogPaginationRobotsProvider, and on page 2+ starts from that provider's value, so a filtered
 * later page keeps the restrictions of both.
 */
class FilteredCategoryRobotsProvider implements RobotsMetaProviderInterface
{
    /**
     * @param LayerResolver $layerResolver
     * @param Config $seoConfig
     * @param CategoryRobotsProvider $categoryRobots
     * @param CatalogPaginationRobotsProvider $paginationRobots
     * @param DirectiveComposer $composer
     */
    public function __construct(
        private readonly LayerResolver                   $layerResolver,
        private readonly Config                          $seoConfig,
        private readonly CategoryRobotsProvider          $categoryRobots,
        private readonly CatalogPaginationRobotsProvider $paginationRobots,
        private readonly DirectiveComposer               $composer
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getHandles(): array
    {
        return ['catalog_category_view'];
    }

    /**
     * @inheritdoc
     */
    public function getRobots(int $storeId): ?string
    {
        if (!$this->seoConfig->isFilteredRobotsEnabled($storeId)) {
            return null;
        }

        $robots = $this->seoConfig->getRobotsFiltered($storeId);
        if (empty($robots)) {
            return null;
        }

        if (empty($this->layerResolver->get()->getState()->getFilters())) {
            return null;
        }

        // The pagination value already carries the category's restrictions.
        $unfiltered = $this->paginationRobots->getRobots($storeId) ?? $this->categoryRobots->getRobots($storeId);

        return $unfiltered === null ? $robots : $this->composer->restrictive($robots, $unfiltered);
    }

    /**
     * @inheritdoc
     */
    public function getSortOrder(): int
    {
        return 300;
    }
}
