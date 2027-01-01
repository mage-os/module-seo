<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Model\Product;

use MageOS\Seo\Model\Product\GtinValidator;
use MageOS\Seo\Model\Product\OverrideMerger;
use PHPUnit\Framework\TestCase;

class OverrideMergerTest extends TestCase
{
    private const GENERAL  = '4006381333931';
    private const SPECIFIC = '5901234123457';

    public function testTheSpecificLevelWinsKeyByKey(): void
    {
        $this->assertSame(
            ['brand' => 'Own', 'color' => 'Red', 'size' => ''],
            $this->merge(['brand' => 'Acme', 'color' => 'Red', 'size' => 'L'], ['brand' => 'Own', 'size' => ''])
        );
    }

    public function testAValidGtinReplacesTheGeneralOneUnderEveryKey(): void
    {
        foreach (GtinValidator::PROPERTIES as $general) {
            foreach (GtinValidator::PROPERTIES as $specific) {
                $this->assertSame(
                    ['brand' => 'Acme', $specific => self::SPECIFIC],
                    $this->merge(['brand' => 'Acme', $general => self::GENERAL], [$specific => self::SPECIFIC]),
                    "$specific over $general"
                );
            }
        }
    }

    public function testAnInvalidGtinLeavesTheGeneralOneUnderEveryKey(): void
    {
        foreach (GtinValidator::PROPERTIES as $general) {
            foreach (GtinValidator::PROPERTIES as $specific) {
                foreach (['INTERNAL-7', [self::SPECIFIC]] as $invalid) {
                    $merged = $this->merge([$general => self::GENERAL], [$specific => $invalid]);

                    $this->assertSame(
                        [$general => self::GENERAL],
                        (new GtinValidator())->validOverrides($merged),
                        "$specific over $general"
                    );
                }
            }
        }
    }

    public function testAnEmptyGtinClearsItsKey(): void
    {
        foreach (['', null] as $empty) {
            $cleared = $this->merge(['gtin13' => self::GENERAL], ['gtin13' => $empty]);

            $this->assertSame(['gtin13' => $empty], $cleared);
            $this->assertSame($cleared, $this->merge($cleared, ['gtin13' => 'bad']), 'It stays cleared.');
        }
    }

    public function testAnInvalidGtinIsKeptWhenThereIsNoneToLeave(): void
    {
        // So the product form still shows what was entered.
        $this->assertSame(['gtin13' => 'bad'], $this->merge([], ['gtin13' => 'bad']));
    }

    /**
     * @param mixed[] $general
     * @param mixed[] $specific
     * @return mixed[]
     */
    private function merge(array $general, array $specific): array
    {
        return (new OverrideMerger(new GtinValidator()))->merge($general, $specific);
    }
}
