<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Model\Product\Stock;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\ModuleListInterface;
use MageOS\Seo\Model\Product\Stock\CatalogInventoryStockReader;
use MageOS\Seo\Model\Product\Stock\MsiStockReader;
use MageOS\Seo\Model\Product\Stock\StockReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * MSI is optional: its stock index is read while MSI is installed and enabled, CatalogInventory's
 * otherwise.
 */
class StockReaderTest extends TestCase
{
    /**
     * The two modules that implement the MSI services used by the reader.
     */
    private const MSI_MODULES = ['Magento_InventorySales', 'Magento_InventoryIndexer'];

    public function testMsisStockIsReadWhileItsModulesAreInstalledAndEnabled(): void
    {
        $rows = ['a' => ['salable' => true, 'quantity' => 1.0]];
        $msi  = $this->createMock(MsiStockReader::class);
        $msi->expects($this->once())->method('read')->willReturn($rows);
        $msi->expects($this->once())->method('getCurrentStockId')->willReturn(2);
        $catalogInventory = $this->createMock(CatalogInventoryStockReader::class);
        $catalogInventory->expects($this->never())->method('read');
        $catalogInventory->expects($this->never())->method('getCurrentStockId');

        $reader = new StockReader(
            $this->moduleList(self::MSI_MODULES),
            $catalogInventory,
            $msi,
            $this->registrar(self::MSI_MODULES)
        );

        $this->assertSame($rows, $reader->read([$this->createStub(ProductInterface::class)]));
        $this->assertSame(2, $reader->getCurrentStockId());
    }

    /**
     * @dataProvider withoutMsi
     * @param string[] $enabled Modules enabled in config.php
     * @param string[] $registered Modules registered by their packages
     * @return void
     */
    #[DataProvider('withoutMsi')]
    public function testCatalogInventorysStockIsReadWithoutThem(array $enabled, array $registered): void
    {
        $rows = ['a' => ['salable' => false, 'quantity' => 0.0]];
        $msi  = $this->createMock(MsiStockReader::class);
        $msi->expects($this->never())->method('read');
        $msi->expects($this->never())->method('getCurrentStockId');
        $catalogInventory = $this->createMock(CatalogInventoryStockReader::class);
        $catalogInventory->expects($this->once())->method('read')->willReturn($rows);
        $catalogInventory->expects($this->once())->method('getCurrentStockId')->willReturn(1);

        $reader = new StockReader(
            $this->moduleList($enabled),
            $catalogInventory,
            $msi,
            $this->registrar($registered)
        );

        $this->assertSame($rows, $reader->read([$this->createStub(ProductInterface::class)]));
        $this->assertSame(1, $reader->getCurrentStockId());
    }

    /**
     * @return array<string, array{string[], string[]}>
     */
    public static function withoutMsi(): array
    {
        return [
            'neither module'            => [[], []],
            'InventoryIndexer disabled' => [['Magento_InventorySales'], self::MSI_MODULES],
            'InventorySales disabled'   => [['Magento_InventoryIndexer'], self::MSI_MODULES],
            'InventoryIndexer removed'  => [self::MSI_MODULES, ['Magento_InventorySales']],
            'InventorySales removed'    => [self::MSI_MODULES, ['Magento_InventoryIndexer']],
            'only InventorySalesApi'    => [['Magento_InventorySalesApi'], ['Magento_InventorySalesApi']],
        ];
    }

    /**
     * Choosing a reader must not load module definitions.
     *
     * @param string[] $modules
     * @return ModuleListInterface
     */
    private function moduleList(array $modules): ModuleListInterface
    {
        $moduleList = $this->createMock(ModuleListInterface::class);
        $moduleList->expects($this->never())->method('getOne');
        $moduleList->expects($this->never())->method('getAll');
        $moduleList->method('has')->willReturnCallback(
            static fn (string $name): bool => \in_array($name, $modules, true)
        );

        return $moduleList;
    }

    /**
     * @param string[] $modules
     * @return ComponentRegistrarInterface
     */
    private function registrar(array $modules): ComponentRegistrarInterface
    {
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnMap(array_map(
            static fn (string $name): array => [ComponentRegistrar::MODULE, $name, '/modules/' . $name],
            $modules
        ));

        return $registrar;
    }
}
