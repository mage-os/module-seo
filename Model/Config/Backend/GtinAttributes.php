<?php

declare(strict_types=1);

namespace MageOS\Seo\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use MageOS\Seo\Model\Config\Source\GtinAttributes as GtinAttributesSource;

/**
 * Refuses attributes the setting doesn't offer, for example through bin/magento config:set.
 */
class GtinAttributes extends Value
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param GtinAttributesSource $source
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param mixed[] $data
     */
    public function __construct(
        Context                               $context,
        Registry                              $registry,
        ScopeConfigInterface                  $config,
        TypeListInterface                     $cacheTypeList,
        private readonly GtinAttributesSource $source,
        ?AbstractResource                     $resource = null,
        ?AbstractDb                           $resourceCollection = null,
        array                                 $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Check the chosen codes against the offered ones, and store them separated by commas.
     *
     * @throws LocalizedException
     * @return $this
     */
    public function beforeSave()
    {
        $value = $this->getValue();
        $codes = \is_array($value) ? $value : explode(',', (string) $value);
        $codes = array_unique(array_filter(array_map('trim', $codes), static fn (string $code): bool => $code !== ''));

        $unknown = $codes === [] ? [] : array_diff($codes, array_column($this->source->toOptionArray(), 'value'));
        if ($unknown !== []) {
            throw new LocalizedException(__(
                'These attributes can\'t be used for a GTIN: %1. Choose text or dropdown attributes that'
                . ' are not Magento\'s own.',
                implode(', ', $unknown)
            ));
        }

        $this->setValue(implode(',', $codes));

        return parent::beforeSave();
    }
}
