<?php

declare(strict_types=1);

namespace MageOS\Seo\Model\Product;

/**
 * Lays a more specific level's Field Value Overrides over a more general one's: a product's over its
 * category's, a store view's over those of all store views.
 *
 * The GTIN keys are one setting under several names, so they are merged together, not key by key.
 */
class OverrideMerger
{
    /**
     * @param GtinValidator $gtinValidator
     */
    public function __construct(
        private readonly GtinValidator $gtinValidator
    ) {
    }

    /**
     * Merge two levels; the specific one wins.
     *
     * A valid GTIN on the specific level replaces every GTIN of the general one, whatever their keys.
     * One that doesn't validate counts as not set and leaves what the general level has under its key.
     * An empty value still clears its key.
     *
     * @param mixed[] $general
     * @param mixed[] $specific
     * @return mixed[]
     */
    public function merge(array $general, array $specific): array
    {
        if ($this->gtinValidator->validOverrides($specific) !== []) {
            return array_merge(array_diff_key($general, array_flip(GtinValidator::PROPERTIES)), $specific);
        }

        $invalid = $this->gtinValidator->invalidOverrides($specific);

        return array_merge($general, array_diff_key($specific, array_intersect_key($invalid, $general)));
    }
}
