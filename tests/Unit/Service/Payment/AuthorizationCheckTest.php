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

use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\Service\Payment\AuthorizationCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuthorizationCheckTest extends TestCase
{
    private const REFERENCE = 'XKBKNABJK';

    public function testMatchingPaymentHasNoMismatches(): void
    {
        self::assertSame([], self::check(self::payment(), 10050, 10050));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, int, string}>
     */
    public static function mismatches(): iterable
    {
        yield 'cart changed while paying' => [[], 10050, 12000, 'cart total'];
        yield 'amount differs from the amount sent' => [['amount' => 9000], 10050, 9000, 'amount sent'];
        yield 'other currency' => [['currency' => 'EUR'], 10050, 10050, 'currency'];
        yield 'test payment on a live shop' => [['testmode' => false], 10050, 10050, 'test mode'];
        yield 'test mode missing' => [['testmode' => null], 10050, 10050, 'test mode'];
        yield 'other order_id' => [['order_id' => 'OTHER1234'], 10050, 10050, 'order_id'];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('mismatches')]
    public function testReportsMismatch(array $override, int $amountSent, int $cartTotal, string $expected): void
    {
        $reasons = self::check(self::payment($override), $amountSent, $cartTotal);

        self::assertCount(1, $reasons);
        self::assertStringContainsString($expected, $reasons[0]);
    }

    /**
     * @return list<string>
     */
    private static function check(Payment $payment, int $amountSent, int $cartTotal): array
    {
        // The shop is in test mode: true is expected.
        return AuthorizationCheck::mismatches($payment, self::REFERENCE, 'dkk', true, $amountSent, $cartTotal);
    }

    /**
     * @param array<string, mixed> $override
     */
    private static function payment(array $override = []): Payment
    {
        return Payment::fromArray(array_filter($override + [
            'id' => 1100000123,
            'state' => 'authorized',
            'amount' => 10050,
            'captured' => 0,
            'refunded' => 0,
            'currency' => 'DKK',
            'order_id' => self::REFERENCE,
            'link' => 'https://pay.pensopay.com/x',
            'testmode' => true,
        ], static fn (mixed $value): bool => $value !== null));
    }
}
