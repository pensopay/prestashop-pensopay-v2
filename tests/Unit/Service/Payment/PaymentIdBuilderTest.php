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

use PensoPay\PrestaShop\Service\Payment\PaymentIdBuilder;
use PHPUnit\Framework\TestCase;

final class PaymentIdBuilderTest extends TestCase
{
    // Fits varchar(9) on PS 8.x and pensopay's [A-Za-z0-9_-]{1,36}.
    public function testBuildsNineCharactersWithoutLookAlikes(): void
    {
        for ($i = 0; $i < 50; ++$i) {
            self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{9}$/', PaymentIdBuilder::build(static fn (): bool => false));
        }
    }

    public function testTriesAgainOnClash(): void
    {
        $seen = [];
        $id = PaymentIdBuilder::build(static function (string $id) use (&$seen): bool {
            $seen[] = $id;

            return count($seen) < 3;
        });

        self::assertCount(3, $seen);
        self::assertSame($seen[2], $id);
    }

    public function testThrowsWhenEveryTryClashes(): void
    {
        $this->expectException(\RuntimeException::class);

        PaymentIdBuilder::build(static fn (): bool => true);
    }
}
