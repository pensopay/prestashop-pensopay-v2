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

use PensoPay\PrestaShop\Service\Payment\OrderReference;
use PHPUnit\Framework\TestCase;

final class OrderReferenceTest extends TestCase
{
    public function testFormat(): void
    {
        self::assertSame('ps42-2-k7f3', OrderReference::build(42, 2, 'k7f3'));
    }

    // The API allows 1-36 characters of [A-Za-z0-9_-]. Cart ID and attempt are INT UNSIGNED columns.
    public function testLargestIdsFitTheApiFormat(): void
    {
        $reference = OrderReference::build(4294967295, 4294967295, OrderReference::generateRandom());

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{1,36}$/', $reference);
    }

    public function testRandomPartVaries(): void
    {
        $randoms = array_map(static fn (): string => OrderReference::generateRandom(), range(1, 20));

        self::assertGreaterThan(1, count(array_unique($randoms)));
    }
}
