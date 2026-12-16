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

namespace PensoPay\PrestaShop\Api\Dto;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * https://docs.pensopay.com/reference/payment-states.md
 */
enum PaymentState: string
{
    case Pending = 'pending';
    case Authorized = 'authorized';
    case Captured = 'captured';
    case Refunded = 'refunded';
    case Canceled = 'canceled';
    case Rejected = 'rejected';
    case Expired = 'expired';

    // The money is held or taken, so the payment gets an order.
    public function isPaid(): bool
    {
        return $this === self::Authorized || $this === self::Captured;
    }

    // Final without money moving: the customer can pay again.
    public function isClosed(): bool
    {
        return $this === self::Canceled || $this === self::Rejected || $this === self::Expired;
    }
}
