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

use PensoPay\PrestaShop\Service\Payment\SecureKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SecureKeyTest extends TestCase
{
    public function testMatchingKey(): void
    {
        self::assertTrue(SecureKey::matches('80914a16a4913a1b', '80914a16a4913a1b'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejected(): iterable
    {
        yield 'wrong key' => ['80914a16a4913a1b', '80914a16a4913a1c'];
        yield 'prefix of key' => ['80914a16a4913a1b', '80914a16'];
        yield 'empty given' => ['80914a16a4913a1b', ''];
        yield 'both empty' => ['', ''];
    }

    #[DataProvider('rejected')]
    public function testRejectsKey(string $expected, string $given): void
    {
        self::assertFalse(SecureKey::matches($expected, $given));
    }
}
