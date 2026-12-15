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

namespace PensoPay\PrestaShop\Service\Payment;

use PensoPay\PrestaShop\Api\Dto\PaymentState;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Where the cart's payment is, as far as the return, status and cancel pages care. The pensopay side is PaymentState.
 */
enum OrderStatus: string
{
    // A cart without any pensopay payment.
    case None = 'none';
    // Payment started, no order yet: the order is created on authorization.
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';

    /**
     * An order exists only once the payment was authorized, so any order state other than cancelled or error counts as paid,
     * "Payment review needed" included. Without an order, the cart's latest transaction decides.
     *
     * @param int|null $orderState null when the cart has no order
     * @param string|null $transactionState the cart's latest pensopay transaction; null when it has none
     * @param int[] $failedOrderStates e.g. PS_OS_CANCELED and PS_OS_ERROR
     */
    public static function of(?int $orderState, ?string $transactionState, array $failedOrderStates): self
    {
        if ($orderState !== null) {
            return in_array($orderState, $failedOrderStates, true) ? self::Failed : self::Paid;
        }

        $closed = [PaymentState::Canceled->value, PaymentState::Rejected->value, PaymentState::Expired->value];

        return match (true) {
            $transactionState === null => self::None,
            in_array($transactionState, $closed, true) => self::Failed,
            default => self::Pending,
        };
    }

    /**
     * The status endpoint's answer; views/js/processing.js reloads on paid or failed.
     */
    public function pollStatus(): string
    {
        return match ($this) {
            self::Paid => 'paid',
            self::Failed => 'failed',
            self::Pending, self::None => 'pending',
        };
    }
}
