<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use MageOS\Seo\Model\Config\Backend\GtinAttributes;
use MageOS\Seo\Model\Config\Source\GtinAttributes as GtinAttributesSource;
use PHPUnit\Framework\TestCase;

class GtinAttributesTest extends TestCase
{
    public function testStoresTheChosenAttributes(): void
    {
        $this->assertSame('erp_upc,pim_ean', $this->save(['erp_upc', 'pim_ean']));
        $this->assertSame('erp_upc,pim_ean', $this->save(' erp_upc, pim_ean,erp_upc'));
    }

    public function testTheSettingCanBeCleared(): void
    {
        $this->assertSame('', $this->save(''));
        $this->assertSame('', $this->save(['']));
    }

    public function testRefusesAnAttributeThatIsNotOffered(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('media_gallery');

        $this->save('erp_upc,media_gallery');
    }

    /**
     * @param string|string[] $value
     * @return string
     */
    private function save(string|array $value): string
    {
        $context = $this->createStub(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createStub(EventManagerInterface::class));
        $source = $this->createStub(GtinAttributesSource::class);
        $source->method('toOptionArray')->willReturn([
            ['value' => 'erp_upc', 'label' => 'ERP UPC (erp_upc)'],
            ['value' => 'pim_ean', 'label' => 'PIM EAN (pim_ean)'],
        ]);

        $model = new GtinAttributes(
            $context,
            $this->createStub(Registry::class),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(TypeListInterface::class),
            $source
        );
        $model->setValue($value);
        $model->beforeSave();

        return (string) $model->getValue();
    }
}
