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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What the return page does. It only reads the order; the callback is what marks it paid.
 */
final class ReturnDecision
{
    public static function decide(OrderStatus $status): ReturnAction
    {
        return match ($status) {
            OrderStatus::Paid => ReturnAction::Confirmation,
            OrderStatus::Pending => ReturnAction::Processing,
            OrderStatus::Failed => ReturnAction::Failed,
            // A verified cart without an order, e.g. the copy put back after a cancel.
            OrderStatus::None => ReturnAction::NotFound,
        };
    }
}
