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
 * What the cancel page does, from the local order and the payment as pensopay reports it.
 */
final class CancelDecision
{
    /**
     * @param PaymentState|null $remote null when the payment could not be fetched
     */
    public static function decide(OrderStatus $local, ?PaymentState $remote): CancelAction
    {
        // Money moved, so never send the customer back to pay again. Refunded means it was paid first.
        if ($local === OrderStatus::Paid
            || in_array($remote, [PaymentState::Authorized, PaymentState::Captured, PaymentState::Refunded], true)) {
            return CancelAction::Confirmation;
        }

        return $remote === PaymentState::Rejected ? CancelAction::RestoreFailed : CancelAction::RestoreCancelled;
    }

    /**
     * Whether the local order may be cancelled: only once pensopay says the payment can no longer complete.
     * Unknown or still pending leaves the order for the callback, so a late payment never lands on a cancelled order.
     */
    public static function closesOrder(?PaymentState $remote): bool
    {
        return in_array($remote, [PaymentState::Canceled, PaymentState::Rejected, PaymentState::Expired], true);
    }
}
