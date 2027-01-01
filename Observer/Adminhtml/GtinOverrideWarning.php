<?php

declare(strict_types=1);

namespace MageOS\Seo\Observer\Adminhtml;

use Magento\Framework\Message\ManagerInterface;
use MageOS\Seo\Model\Product\GtinValidator;

/**
 * Tells the admin which of the saved Field Value Overrides are ignored because they aren't valid GTINs.
 *
 * Without it nothing would: the store shows the next GTIN it finds, and so may the form.
 */
class GtinOverrideWarning
{
    /**
     * @param GtinValidator $gtinValidator
     * @param ManagerInterface $messageManager
     */
    public function __construct(
        private readonly GtinValidator    $gtinValidator,
        private readonly ManagerInterface $messageManager
    ) {
    }

    /**
     * Add a warning when any GTIN among the overrides doesn't validate.
     *
     * @param mixed[] $overrides
     * @return void
     */
    public function addFor(array $overrides): void
    {
        $invalid = $this->gtinValidator->invalidOverrides($overrides);
        if ($invalid === []) {
            return;
        }

        $this->messageManager->addWarningMessage((string) __(
            'These GTIN overrides are not valid and are ignored: %1. A GTIN has 8, 12, 13 or 14 digits and a'
            . ' correct check digit.',
            implode(', ', array_keys($invalid))
        ));
    }
}
