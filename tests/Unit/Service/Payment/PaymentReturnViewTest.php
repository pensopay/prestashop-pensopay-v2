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
use PensoPay\PrestaShop\Service\Payment\OrderStatus;
use PensoPay\PrestaShop\Service\Payment\PaymentReturnView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentReturnViewTest extends TestCase
{
    /**
     * @param array<string, mixed> $override
     */
    private static function payment(array $override = []): Payment
    {
        /** @var array<string, mixed> $data */
        $data = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Fixtures/Api/payment_authorized.json'), true);

        return Payment::fromArray(array_merge($data, $override));
    }

    public function testPaidCardPaymentShowsDetails(): void
    {
        $view = PaymentReturnView::create(OrderStatus::Paid, self::payment());

        self::assertNotNull($view);
        self::assertFalse($view->pending);
        self::assertSame('Visa', $view->methodLabel);
        self::assertSame('PP-1100000123', $view->reference);
        self::assertSame(PaymentReturnView::STATUS_AUTHORIZED, $view->status);
    }

    // The order state is the source of truth: a pending order never shows payment details.
    public function testPendingOrderShowsNoDetails(): void
    {
        $view = PaymentReturnView::create(OrderStatus::Pending, self::payment());

        self::assertNotNull($view);
        self::assertTrue($view->pending);
        self::assertNull($view->reference);
    }

    public function testFailedOrderShowsNothing(): void
    {
        self::assertNull(PaymentReturnView::create(OrderStatus::Failed, self::payment()));
    }

    public function testPaymentThatCouldNotBeLoadedShowsGenericBox(): void
    {
        $view = PaymentReturnView::create(OrderStatus::Paid, null);

        self::assertNotNull($view);
        self::assertFalse($view->pending);
        self::assertNull($view->methodLabel);
        self::assertNull($view->status);
    }

    /**
     * @return iterable<string, array{string, int, string|null}>
     */
    public static function statuses(): iterable
    {
        yield 'authorized' => ['authorized', 0, PaymentReturnView::STATUS_AUTHORIZED];
        yield 'captured' => ['captured', 10200, PaymentReturnView::STATUS_CAPTURED];
        yield 'refunded' => ['refunded', 10200, null];
    }

    #[DataProvider('statuses')]
    public function testStatus(string $state, int $captured, ?string $expected): void
    {
        $view = PaymentReturnView::create(OrderStatus::Paid, self::payment(['state' => $state, 'captured' => $captured]));

        self::assertSame($expected, $view?->status);
    }

    // No reference from the API: the payment ID still lets support find it.
    public function testFallsBackToPaymentId(): void
    {
        $data = self::payment(['reference' => null, 'payment_details' => ['method' => 'mobilepay']]);
        $view = PaymentReturnView::create(OrderStatus::Paid, $data);

        self::assertSame('1100000123', $view?->reference);
        self::assertSame('MobilePay', $view?->methodLabel);
        self::assertFalse($view?->card);
    }
}
