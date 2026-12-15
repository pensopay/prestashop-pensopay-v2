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
 * What the return page does, once it has tried to create a late order.
 */
final class ReturnDecision
{
    public static function decide(OrderStatus $status): ReturnAction
    {
        return match ($status) {
            OrderStatus::Paid => ReturnAction::Confirmation,
            // Not authorized yet, or pensopay couldn't be asked: wait for the callback.
            OrderStatus::Pending => ReturnAction::Processing,
            OrderStatus::Failed => ReturnAction::Failed,
            // A verified cart that never started a pensopay payment.
            OrderStatus::None => ReturnAction::NotFound,
        };
    }
}
