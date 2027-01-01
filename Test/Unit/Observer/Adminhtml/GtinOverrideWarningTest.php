<?php

declare(strict_types=1);

namespace MageOS\Seo\Test\Unit\Observer\Adminhtml;

use Magento\Framework\Message\ManagerInterface;
use MageOS\Seo\Model\Product\GtinValidator;
use MageOS\Seo\Observer\Adminhtml\GtinOverrideWarning;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GtinOverrideWarningTest extends TestCase
{
    /**
     * @dataProvider overrides
     * @param mixed[] $overrides
     * @param string|null $named The keys the warning names, null for no warning
     * @return void
     */
    #[DataProvider('overrides')]
    public function testNamesTheInvalidGtins(array $overrides, ?string $named): void
    {
        $warnings = [];
        $messages = $this->createStub(ManagerInterface::class);
        $messages->method('addWarningMessage')->willReturnCallback(
            static function (string $message) use (&$warnings, $messages): ManagerInterface {
                $warnings[] = $message;

                return $messages;
            }
        );

        (new GtinOverrideWarning(new GtinValidator(), $messages))->addFor($overrides);

        $this->assertCount($named === null ? 0 : 1, $warnings);
        if ($named !== null) {
            $this->assertStringContainsString("are ignored: $named. ", $warnings[0]);
        }
    }

    /**
     * @return array<string, array{mixed[], string|null}>
     */
    public static function overrides(): array
    {
        return [
            'none'                 => [[], null],
            'another field'        => [['brand' => 'bad'], null],
            'valid'                => [['gtin13' => '4006381333931', 'gtin' => '0360-0029 1452'], null],
            'empty clears'         => [['gtin13' => '', 'gtin12' => null], null],
            'letters'              => [['gtin13' => 'bad'], 'gtin13'],
            'wrong check digit'    => [['gtin12' => '036000291453'], 'gtin12'],
            'not a single value'   => [['gtin14' => ['4006381333931']], 'gtin14'],
            'next to a valid one'  => [['gtin13' => '4006381333931', 'gtin8' => '1'], 'gtin8'],
            'two'                  => [['gtin' => 'x', 'gtin13' => 0], 'gtin13, gtin'],
        ];
    }
}
