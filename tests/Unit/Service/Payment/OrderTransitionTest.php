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

use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Service\Payment\OrderStage;
use PensoPay\PrestaShop\Service\Payment\OrderTransition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderTransitionTest extends TestCase
{
    /**
     * @return iterable<string, array{OrderStage, PaymentState}>
     */
    public static function forwardMoves(): iterable
    {
        yield 'authorized → captured' => [OrderStage::Authorized, PaymentState::Captured];
        yield 'authorized → refunded' => [OrderStage::Authorized, PaymentState::Refunded];
        yield 'authorized → cancelled' => [OrderStage::Authorized, PaymentState::Canceled];
        yield 'captured → refunded' => [OrderStage::Captured, PaymentState::Refunded];
        yield 'shipped → refunded' => [OrderStage::Shipped, PaymentState::Refunded];
        yield 'backorder → refunded' => [OrderStage::Backorder, PaymentState::Refunded];
        yield 'backorder → cancelled' => [OrderStage::Backorder, PaymentState::Canceled];
    }

    #[DataProvider('forwardMoves')]
    public function testAllowsForwardMove(OrderStage $from, PaymentState $event): void
    {
        self::assertTrue(OrderTransition::allows($from, $event));
    }

    /**
     * @return iterable<string, array{OrderStage, PaymentState}>
     */
    public static function refusedMoves(): iterable
    {
        yield 'backwards: authorized after captured' => [OrderStage::Captured, PaymentState::Authorized];
        yield 'backwards: cancel after capture' => [OrderStage::Captured, PaymentState::Canceled];
        yield 'shipped not moved back' => [OrderStage::Shipped, PaymentState::Captured];
        yield 'shipped not cancelled' => [OrderStage::Shipped, PaymentState::Canceled];
        yield 'refunded is final' => [OrderStage::Refunded, PaymentState::Captured];
        yield 'cancelled is final' => [OrderStage::Cancelled, PaymentState::Captured];
        yield 'backorder stays a backorder on capture' => [OrderStage::Backorder, PaymentState::Captured];
        yield 'already there' => [OrderStage::Captured, PaymentState::Captured];
        yield 'review needed is left to the merchant' => [OrderStage::Other, PaymentState::Captured];
        yield 'expired never moves an order' => [OrderStage::Authorized, PaymentState::Expired];
    }

    #[DataProvider('refusedMoves')]
    public function testRefusesOtherMoves(OrderStage $from, PaymentState $event): void
    {
        self::assertFalse(OrderTransition::allows($from, $event));
    }
}
