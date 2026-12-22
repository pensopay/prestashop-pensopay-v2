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
 * Orders only move forward: authorized → captured → refunded, or authorized → cancelled.
 * A backorder is refunded or cancelled like an authorized order, but a capture leaves it a backorder until it is restocked.
 * Callbacks can arrive late or out of order, so an outdated one must not revert an order.
 */
final class OrderTransition
{
    /**
     * @return bool false when the order is already there, further along, or never moved automatically
     */
    public static function allows(OrderStage $from, PaymentState $event): bool
    {
        return match ($event) {
            PaymentState::Captured => $from === OrderStage::Authorized,
            // A refund after shipping is a return, so shipped orders move to refunded too.
            PaymentState::Refunded => in_array($from, [OrderStage::Authorized, OrderStage::Backorder, OrderStage::Captured, OrderStage::Shipped], true),
            PaymentState::Canceled => $from === OrderStage::Authorized || $from === OrderStage::Backorder,
            // The order is created on authorization; the other states never move an existing order.
            default => false,
        };
    }
}
