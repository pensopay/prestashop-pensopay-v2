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

namespace PensoPay\PrestaShop\Tests\Unit\Api;

use PensoPay\PrestaShop\Api\Environment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testExactLiveValueSelectsLive(): void
    {
        self::assertSame(Environment::Live, Environment::fromConfig('live'));
    }

    public function testTestValueSelectsTest(): void
    {
        self::assertSame(Environment::Test, Environment::fromConfig('test'));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function nonLiveValues(): iterable
    {
        yield 'null (key missing)' => [null];
        yield 'empty string' => [''];
        yield 'upper case' => ['LIVE'];
        yield 'mixed case' => ['Live'];
        yield 'trailing space' => ['live '];
        yield 'leading space' => [' live'];
        yield 'numeric true' => ['1'];
        yield 'garbage' => ['production'];
    }

    #[DataProvider('nonLiveValues')]
    public function testAnyOtherValueFallsBackToTest(?string $value): void
    {
        self::assertSame(Environment::Test, Environment::fromConfig($value));
    }

    public function testIsTest(): void
    {
        self::assertTrue(Environment::Test->isTest());
        self::assertFalse(Environment::Live->isTest());
    }

    public function testValuesAreStableForStoredConfiguration(): void
    {
        // These strings are stored in PrestaShop configuration. Changing them breaks existing shops.
        self::assertSame('live', Environment::Live->value);
        self::assertSame('test', Environment::Test->value);
    }
}
