<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Pensopay <support@pensopay.com>
 * @copyright Since 2026 Pensopay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
declare(strict_types=1);

namespace PensoPay\PrestaShop\Tests\Unit\Service\Payment;

use PensoPay\PrestaShop\Service\Payment\MinorUnits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MinorUnitsTest extends TestCase
{
    /**
     * @return iterable<string, array{float, string, int}>
     */
    public static function amounts(): iterable
    {
        yield 'two decimals' => [100.50, 'DKK', 10050];
        yield 'float error rounds to nearest' => [19.99, 'EUR', 1999];
        yield 'zero decimals' => [1234.0, 'ISK', 1234];
        yield 'three decimals, lowercase code' => [1.234, 'kwd', 1234];
    }

    #[DataProvider('amounts')]
    public function testConvertsByIsoExponent(float $amount, string $currency, int $expected): void
    {
        self::assertSame($expected, MinorUnits::fromDecimal($amount, $currency));
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function formats(): iterable
    {
        yield 'two decimals, leading zero' => [2505, 'DKK', '25.05 DKK'];
        yield 'zero decimals' => [1234, 'isk', '1234 ISK'];
        yield 'three decimals, less than one' => [45, 'KWD', '0.045 KWD'];
    }

    #[DataProvider('formats')]
    public function testFormatsByIsoExponent(int $amount, string $currency, string $expected): void
    {
        self::assertSame($expected, MinorUnits::format($amount, $currency));
    }
}
