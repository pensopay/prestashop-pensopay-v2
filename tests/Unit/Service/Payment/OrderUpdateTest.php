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
use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Service\Payment\OrderStage;
use PensoPay\PrestaShop\Service\Payment\OrderUpdate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderUpdateTest extends TestCase
{
    /**
     * @return iterable<string, array{PaymentState, OrderStage, Payment, int, int, OrderStage}>
     */
    public static function moves(): iterable
    {
        yield 'capture moves an authorized order' => [PaymentState::Captured, OrderStage::Authorized, self::payment('captured', 10000, 0), 0, 0, OrderStage::Captured];
        yield 'capture moves an authorized order whose amount is already saved' => [PaymentState::Captured, OrderStage::Authorized, self::payment('captured', 10000, 0), 10000, 0, OrderStage::Captured];
        yield 'full refund moves even when its amount is already saved' => [PaymentState::Refunded, OrderStage::Captured, self::payment('refunded', 10000, 10000), 10000, 10000, OrderStage::Refunded];
        yield 'full refund moves a captured order' => [PaymentState::Refunded, OrderStage::Captured, self::payment('refunded', 10000, 10000), 10000, 0, OrderStage::Refunded];
        yield 'full refund after earlier partial refund' => [PaymentState::Refunded, OrderStage::Captured, self::payment('refunded', 10000, 10000), 10000, 4000, OrderStage::Refunded];
        yield 'full refund moves a shipped order' => [PaymentState::Refunded, OrderStage::Shipped, self::payment('refunded', 10000, 10000), 10000, 0, OrderStage::Refunded];
        yield 'cancel moves an authorized order' => [PaymentState::Canceled, OrderStage::Authorized, self::payment('canceled', 0, 0), 0, 0, OrderStage::Cancelled];
    }

    #[DataProvider('moves')]
    public function testMovesOrder(PaymentState $event, OrderStage $stage, Payment $payment, int $previousCaptured, int $previousRefunded, OrderStage $expected): void
    {
        $update = OrderUpdate::decide($event, $stage, $payment, $previousCaptured, $previousRefunded);

        self::assertSame($expected, $update->moveTo);
        self::assertNull($update->note);
    }

    public function testPartialCaptureMovesAndNotesAmount(): void
    {
        $update = OrderUpdate::decide(PaymentState::Captured, OrderStage::Authorized, self::payment('captured', 5000, 0), 0, 0);

        self::assertSame(OrderStage::Captured, $update->moveTo);
        self::assertSame('pensopay: 50.00 DKK of 100.00 DKK captured.', $update->note);
    }

    /**
     * @return iterable<string, array{PaymentState, OrderStage, Payment, int, int, string}>
     */
    public static function notes(): iterable
    {
        yield 'partial refund keeps the state' => [PaymentState::Refunded, OrderStage::Captured, self::payment('refunded', 10000, 2500), 10000, 0, 'pensopay: 25.00 DKK refunded (total refunded 25.00 DKK).'];
        yield 'second partial refund notes only its own amount' => [PaymentState::Refunded, OrderStage::Captured, self::payment('refunded', 10000, 4000), 10000, 2500, 'pensopay: 15.00 DKK refunded (total refunded 40.00 DKK).'];
        yield 'capture after shipping keeps it shipped' => [PaymentState::Captured, OrderStage::Shipped, self::payment('captured', 10000, 0), 0, 0, 'pensopay: 100.00 DKK captured (total captured 100.00 DKK).'];
        yield 'cancel after shipping keeps it shipped' => [PaymentState::Canceled, OrderStage::Shipped, self::payment('canceled', 0, 0), 0, 0, 'pensopay: the payment was cancelled, but the order was not changed because of its current state. Check the order.'];
        yield 'capture keeps a backorder' => [PaymentState::Captured, OrderStage::Backorder, self::payment('captured', 10000, 0), 0, 0, 'pensopay: 100.00 DKK captured (total captured 100.00 DKK).'];
        yield 'review needed is left to the merchant' => [PaymentState::Captured, OrderStage::Other, self::payment('captured', 10000, 0), 0, 0, 'pensopay: 100.00 DKK captured (total captured 100.00 DKK).'];
    }

    #[DataProvider('notes')]
    public function testAddsNoteInsteadOfMoving(PaymentState $event, OrderStage $stage, Payment $payment, int $previousCaptured, int $previousRefunded, string $expected): void
    {
        $update = OrderUpdate::decide($event, $stage, $payment, $previousCaptured, $previousRefunded);

        self::assertNull($update->moveTo);
        self::assertSame($expected, $update->note);
    }

    /**
     * @return iterable<string, array{PaymentState, OrderStage, Payment, int, int}>
     */
    public static function nothing(): iterable
    {
        yield 'repeated capture' => [PaymentState::Captured, OrderStage::Captured, self::payment('captured', 10000, 0), 10000, 0];
        yield 'older refund after a newer one' => [PaymentState::Refunded, OrderStage::Captured, self::payment('refunded', 10000, 2500), 10000, 4000];
        yield 'repeated cancel' => [PaymentState::Canceled, OrderStage::Cancelled, self::payment('canceled', 0, 0), 0, 0];
    }

    #[DataProvider('nothing')]
    public function testIgnoresStaleOrRepeatedEvent(PaymentState $event, OrderStage $stage, Payment $payment, int $previousCaptured, int $previousRefunded): void
    {
        self::assertTrue(OrderUpdate::decide($event, $stage, $payment, $previousCaptured, $previousRefunded)->isNothing());
    }

    private static function payment(string $state, int $captured, int $refunded): Payment
    {
        return Payment::fromArray([
            'id' => 1100000123,
            'state' => $state,
            'amount' => 10000,
            'captured' => $captured,
            'refunded' => $refunded,
            'currency' => 'DKK',
            'order_id' => 'ps-42',
            'link' => 'https://pay.pensopay.com/x',
        ]);
    }
}
