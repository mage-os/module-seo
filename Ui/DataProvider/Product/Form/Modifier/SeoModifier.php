<?php

declare(strict_types=1);

namespace MageOS\Seo\Ui\DataProvider\Product\Form\Modifier;

use Magento\Framework\App\RequestInterface;
use Magento\Ui\Component\Form\Element\DataType\Text;
use Magento\Ui\Component\Form\Element\Select;
use Magento\Ui\Component\Form\Element\Textarea;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Magento\Ui\DataProvider\Modifier\ModifierInterface;
use MageOS\Seo\Model\Config\Source\RobotsMeta\ProductOverride as ProductRobotsMeta;
use MageOS\Seo\Model\Product\OverrideRepository;

class SeoModifier implements ModifierInterface
{
    /**
     * Data scope of the Advanced SEO fieldset.
     *
     * product_form.xml declares no form-level dataScope, and an empty fieldset scope inherits
     * the parent's, so an empty value would bind the fields outside the provider's "data"
     * branch: modifyData() values would never show, and the form would post the untouched
     * loaded values instead of the edited ones. With "data" the fields bind to
     * data.mageos_seo_* and are submitted as top-level POST fields.
     */
    public const DATA_SCOPE = 'data';

    public const FIELD_OVERRIDE_FIELDS = 'mageos_seo_override_fields';
    public const FIELD_ROBOTS_META     = 'mageos_seo_robots_meta';

    /**
     * @param RequestInterface $request
     * @param OverrideRepository $productOverrideRepository
     * @param ProductRobotsMeta $robotsMetaSource
     */
    public function __construct(
        private readonly RequestInterface          $request,
        private readonly OverrideRepository $productOverrideRepository,
        private readonly ProductRobotsMeta         $robotsMetaSource
    ) {
    }

    /**
     * Inject the Advanced SEO fieldset into the product edit form meta.
     *
     * @param mixed[] $meta
     * @return mixed[]
     */
    public function modifyMeta(array $meta): array
    {
        $usesDefault = $this->hasDefault()
            ? $this->usesDefault($this->productOverrideRepository->getForScope($this->productId(), $this->storeId()))
            : [];

        $meta['mageos_seo_advanced'] = [
            'arguments' => [
                'data' => [
                    'config' => [
                        'label'         => __('Advanced SEO'),
                        'collapsible'   => true,
                        'opened'        => false,
                        'componentType' => Fieldset::NAME,
                        'dataScope'     => self::DATA_SCOPE,
                        'sortOrder'     => 500,
                    ],
                ],
            ],
            'children' => [
                'mageos_seo_override_notice' => [
                    'arguments' => [
                        'data' => [
                            'config' => [
                                'label'         => '',
                                'notice'        => __(
                                    'Per-product overrides take precedence over category and attribute values.'
                                    . ' Leave empty to use the category or global setting.'
                                ),
                                'componentType' => Field::NAME,
                                'formElement'   => 'hidden',
                                'dataType'      => Text::NAME,
                                'dataScope'     => 'mageos_seo_override_notice',
                                'sortOrder'     => 5,
                                'visible'       => true,
                            ],
                        ],
                    ],
                ],
                self::FIELD_OVERRIDE_FIELDS => [
                    'arguments' => [
                        'data' => [
                            'config' => [
                                'label'         => __('Field Value Overrides (JSON)'),
                                'notice'        => $this->overrideFieldsNotice($usesDefault !== []),
                                'componentType' => Field::NAME,
                                'formElement'   => Textarea::NAME,
                                'dataType'      => Text::NAME,
                                'dataScope'     => self::FIELD_OVERRIDE_FIELDS,
                                'sortOrder'     => 10,
                                'rows'          => 6,
                            ] + $this->useDefaultCheckbox($usesDefault[self::FIELD_OVERRIDE_FIELDS] ?? null),
                        ],
                    ],
                ],
                self::FIELD_ROBOTS_META => [
                    'arguments' => [
                        'data' => [
                            'config' => [
                                'label'         => __('Robots Meta Override'),
                                'notice'        => __('Override robots meta for this specific product page.'),
                                'componentType' => Field::NAME,
                                'formElement'   => Select::NAME,
                                'dataType'      => Text::NAME,
                                'dataScope'     => self::FIELD_ROBOTS_META,
                                'sortOrder'     => 20,
                            ] + $this->useDefaultCheckbox($usesDefault[self::FIELD_ROBOTS_META] ?? null),
                            'options' => $this->robotsMetaSource->toOptionArray(),
                        ],
                    ],
                ],
            ],
        ];

        return $meta;
    }

    /**
     * Inject saved product SEO overrides into form data.
     *
     * In a store view each field shows that store view's own value or, with "Use Default Value"
     * ticked, the one of All Store Views. Never the two merged: the form posts what it shows.
     *
     * @param mixed[] $data
     * @return mixed[]
     */
    public function modifyData(array $data): array
    {
        $productId = $this->productId();
        if ($productId <= 0) {
            return $data;
        }

        $row = $this->productOverrideRepository->getForScope($productId, $this->storeId());
        if ($this->hasDefault()) {
            $usesDefault   = $this->usesDefault($row);
            $allStoreViews = $this->productOverrideRepository->getForScope($productId, 0);
            $row           = [
                'override_fields' => $usesDefault[self::FIELD_OVERRIDE_FIELDS]
                    ? $allStoreViews['override_fields']
                    : $row['override_fields'],
                'robots_meta'     => $usesDefault[self::FIELD_ROBOTS_META]
                    ? $allStoreViews['robots_meta']
                    : $row['robots_meta'],
            ];
            // The ticks post their state only once the browser has drawn them.
            foreach ($usesDefault as $field => $isDefault) {
                $data[$productId]['use_default'][$field] = (int) $isDefault;
            }
        }

        $data[$productId][self::FIELD_OVERRIDE_FIELDS] = $row['override_fields'] !== []
            ? json_encode($row['override_fields'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            : '';
        $data[$productId][self::FIELD_ROBOTS_META]     = $row['robots_meta'] ?? '';

        return $data;
    }

    /**
     * Whether the fields can inherit: not for a new product, nor in All Store Views.
     *
     * @return bool
     */
    private function hasDefault(): bool
    {
        return $this->productId() > 0 && $this->storeId() > 0;
    }

    /**
     * Which fields of the store view being edited have no value of their own.
     *
     * @param mixed[] $own The store view's row
     * @return array<string, bool>
     */
    private function usesDefault(array $own): array
    {
        return [
            self::FIELD_OVERRIDE_FIELDS => $own['override_fields'] === [],
            self::FIELD_ROBOTS_META     => $own['robots_meta'] === null,
        ];
    }

    /**
     * Core's "Use Default Value" tick, as the product's attributes have it.
     *
     * @param bool|null $isDefault Null for a field without one
     * @return mixed[]
     */
    private function useDefaultCheckbox(?bool $isDefault): array
    {
        return $isDefault === null ? [] : [
            'service'  => ['template' => 'ui/form/element/helper/service'],
            'disabled' => $isDefault,
        ];
    }

    /**
     * The help text under the overrides field.
     *
     * @param bool $isStoreView
     * @return string
     */
    private function overrideFieldsNotice(bool $isStoreView): string
    {
        $notice = (string) __('JSON key/value pairs overriding schema fields for this product.'
            . ' Example: {"gtin13":"0123456789012","color":"Midnight Blue"}');

        return $isStoreView
            ? $notice . ' ' . __('Keys you leave out keep their value from All Store Views.')
            : $notice;
    }

    /**
     * The product being edited.
     *
     * @return int 0 for a new product
     */
    private function productId(): int
    {
        return max(0, (int) $this->request->getParam('id'));
    }

    /**
     * The store view being edited, 0 for All Store Views.
     *
     * Admin product pages pass it as the "store" request parameter; the adminhtml current store is
     * always store 0, so the store manager would always give the default scope.
     *
     * @return int
     */
    private function storeId(): int
    {
        return max(0, (int) $this->request->getParam('store', 0));
    }
}
