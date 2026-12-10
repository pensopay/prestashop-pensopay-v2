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

namespace PensoPay\PrestaShop\Tests\Unit\Api\Dto;

use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentTest extends TestCase
{
    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private static function data(array $override = []): array
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/../../../Fixtures/Api/payment_authorized.json'), true);
        self::assertIsArray($data);

        return array_merge($data, $override);
    }

    public function testMapsFixture(): void
    {
        $payment = Payment::fromArray(self::data());

        self::assertSame(1100000123, $payment->id);
        self::assertSame(PaymentState::Authorized, $payment->state);
        self::assertSame(10050, $payment->amount);
        self::assertSame(150, $payment->cardFee);
        self::assertSame('ps-42', $payment->orderId);
        self::assertSame('https://pay.pensopay.com/9b2f6a7e-1c3d-4e5f-8a9b-0c1d2e3f4a5b', $payment->link);
        self::assertSame(['ps_order_id' => '42', 'ps_order_reference' => 'XKBKNABJK'], $payment->variables);
        self::assertSame('card', $payment->method);
        self::assertSame('visa', $payment->brand);
    }

    public function testHoldsNoCustomerData(): void
    {
        $dump = print_r(Payment::fromArray(self::data()), true);

        self::assertStringNotContainsString('Jane', $dump);
        self::assertStringNotContainsString('jane@example.test', $dump);
    }

    public function testKeepsUnknownStateInsteadOfFailing(): void
    {
        $payment = Payment::fromArray(self::data(['state' => 'disputed']));

        self::assertNull($payment->state);
        self::assertSame('disputed', $payment->stateRaw);
    }

    public function testOptionalFieldsMayBeMissing(): void
    {
        $data = self::data();
        unset($data['card_fee'], $data['variables'], $data['payment_details'], $data['reference']);

        $payment = Payment::fromArray($data);

        self::assertSame(0, $payment->cardFee);
        self::assertSame([], $payment->variables);
        self::assertNull($payment->method);
        self::assertNull($payment->brand);
    }

    /**
     * @return iterable<string, array{string, int, int, int, int, bool}>
     */
    public static function amounts(): iterable
    {
        // state, captured, refunded => capturable, refundable, fully captured
        yield 'authorized' => ['authorized', 0, 0, 10200, 0, false];
        yield 'partially captured' => ['captured', 5000, 0, 5200, 5000, false];
        yield 'fully captured with fee' => ['captured', 10200, 0, 0, 10200, true];
        yield 'partly captured, then refunded' => ['refunded', 5000, 2500, 0, 2500, false];
        yield 'canceled' => ['canceled', 0, 0, 0, 0, false];
    }

    #[DataProvider('amounts')]
    public function testAmountHelpers(string $state, int $captured, int $refunded, int $capturable, int $refundable, bool $fullyCaptured): void
    {
        $payment = Payment::fromArray(self::data(['state' => $state, 'captured' => $captured, 'refunded' => $refunded]));

        self::assertSame($capturable, $payment->capturableAmount());
        self::assertSame($refundable, $payment->refundableAmount());
        self::assertSame($fullyCaptured, $payment->isFullyCaptured());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidData(): iterable
    {
        yield 'amount as float' => [['amount' => 100.5]];
        yield 'state missing' => [['state' => null]];
        yield 'non-string variable' => [['variables' => ['ps_order_id' => 42]]];
        yield 'method not a string' => [['payment_details' => ['method' => 1]]];
        yield 'brand not a string' => [['payment_details' => ['method' => 'card', 'brand' => ['visa']]]];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidData')]
    public function testRejectsInvalidField(array $override): void
    {
        $this->expectException(UnexpectedResponseException::class);

        Payment::fromArray(self::data($override));
    }
}
