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

namespace PensoPay\PrestaShop\Service\Email;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Which emails wait for payment. The order exists before the customer pays, so core and ps_emailalerts
 * would otherwise confirm an unpaid order.
 */
final class HeldEmailPolicy
{
    // order_conf: core's customer confirmation. new_order: ps_emailalerts' merchant alert.
    private const HELD = ['order_conf', 'new_order'];
    // The customer never heard of an unpaid order, so its cancellation would only confuse.
    private const DROPPED = ['order_canceled'];

    /**
     * Lets the caller skip the order lookup for every other email.
     */
    public static function concerns(string $template): bool
    {
        return in_array($template, self::HELD, true) || in_array($template, self::DROPPED, true);
    }

    /**
     * "Never paid", not "in the pending state": ps_emailalerts sends new_order before core sets the order's first state.
     */
    public static function decide(string $template, bool $isPensopayOrder, bool $hasBeenPaid): EmailAction
    {
        if (!$isPensopayOrder || $hasBeenPaid) {
            return EmailAction::Send;
        }
        if (in_array($template, self::HELD, true)) {
            return EmailAction::Hold;
        }

        return in_array($template, self::DROPPED, true) ? EmailAction::Drop : EmailAction::Send;
    }
}
