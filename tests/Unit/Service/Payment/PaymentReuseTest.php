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
use PensoPay\PrestaShop\Service\Payment\PaymentReuse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentReuseTest extends TestCase
{
    public function testReusesUnchangedOpenPayment(): void
    {
        self::assertTrue(PaymentReuse::canReuse(self::payment(), 'card', 'card', 10050, 'dkk', true));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, int, bool}>
     */
    public static function changed(): iterable
    {
        yield 'cart total changed' => [[], 'card', 12000, true];
        yield 'other method chosen' => [[], 'mobilepay', 10050, true];
        yield 'environment switched' => [[], 'card', 10050, false];
        yield 'payment no longer open' => [['state' => 'expired'], 'card', 10050, true];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('changed')]
    public function testCreatesNewPaymentWhenSomethingChanged(array $override, string $method, int $amount, bool $testMode): void
    {
        self::assertFalse(PaymentReuse::canReuse(self::payment($override), 'card', $method, $amount, 'DKK', $testMode));
    }

    /**
     * @param array<string, mixed> $override
     */
    private static function payment(array $override = []): Payment
    {
        return Payment::fromArray($override + [
            'id' => 1100000123,
            'state' => 'pending',
            'amount' => 10050,
            'captured' => 0,
            'refunded' => 0,
            'currency' => 'DKK',
            'order_id' => 'XKBKNABJK',
            'link' => 'https://pay.pensopay.com/x',
            'testmode' => true,
        ]);
    }
}
