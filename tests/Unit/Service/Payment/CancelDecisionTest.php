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
use PensoPay\PrestaShop\Service\Payment\CancelAction;
use PensoPay\PrestaShop\Service\Payment\CancelDecision;
use PensoPay\PrestaShop\Service\Payment\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CancelDecisionTest extends TestCase
{
    /**
     * @return iterable<string, array{OrderStatus, PaymentState|null, CancelAction}>
     */
    public static function cases(): iterable
    {
        yield 'callback already marked paid' => [OrderStatus::Paid, null, CancelAction::Confirmation];
        yield 'authorized before callback' => [OrderStatus::Pending, PaymentState::Authorized, CancelAction::Confirmation];
        yield 'captured before callback' => [OrderStatus::Pending, PaymentState::Captured, CancelAction::Confirmation];
        yield 'refunded' => [OrderStatus::Pending, PaymentState::Refunded, CancelAction::Confirmation];
        yield 'card rejected' => [OrderStatus::Pending, PaymentState::Rejected, CancelAction::RestoreFailed];
        yield 'customer cancelled' => [OrderStatus::Pending, PaymentState::Pending, CancelAction::RestoreCancelled];
        yield 'payment lookup failed' => [OrderStatus::Pending, null, CancelAction::RestoreCancelled];
        yield 'cancel page reloaded' => [OrderStatus::Failed, PaymentState::Canceled, CancelAction::RestoreCancelled];
    }

    #[DataProvider('cases')]
    public function testDecides(OrderStatus $local, ?PaymentState $remote, CancelAction $expected): void
    {
        self::assertSame($expected, CancelDecision::decide($local, $remote));
    }

    /**
     * @return iterable<string, array{PaymentState|null, bool}>
     */
    public static function closing(): iterable
    {
        yield 'cancelled at pensopay' => [PaymentState::Canceled, true];
        yield 'expired' => [PaymentState::Expired, true];
        yield 'still pending' => [PaymentState::Pending, false];
        yield 'lookup failed' => [null, false];
    }

    #[DataProvider('closing')]
    public function testClosesOrderOnlyWhenPaymentCannotComplete(?PaymentState $remote, bool $expected): void
    {
        self::assertSame($expected, CancelDecision::closesOrder($remote));
    }
}
