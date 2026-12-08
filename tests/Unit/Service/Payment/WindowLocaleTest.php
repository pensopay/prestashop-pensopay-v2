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

use PensoPay\PrestaShop\Service\Payment\WindowLocale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WindowLocaleTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function locales(): iterable
    {
        yield 'PrestaShop format' => ['da-DK', 'da_DK'];
        yield 'odd casing' => ['EN-us', 'en_US'];
        yield 'region code' => ['es-419', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('locales')]
    public function testMapsToWindowLocale(string $locale, ?string $expected): void
    {
        self::assertSame($expected, WindowLocale::fromPrestaShop($locale));
    }
}
