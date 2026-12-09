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
 * Where the PrestaShop order is, as far as the return and cancel pages care. The pensopay side is PaymentState.
 */
enum OrderStatus: string
{
    case None = 'none';
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';

    /**
     * Any state other than pending, cancelled or error means the order moved on after payment
     * (paid, shipped, refunded, ...), so it counts as paid.
     *
     * @param int|null $currentState null when the cart has no order
     * @param int[] $failedStates e.g. PS_OS_CANCELED and PS_OS_ERROR
     */
    public static function fromOrderState(?int $currentState, int $pendingState, array $failedStates): self
    {
        return match (true) {
            $currentState === null => self::None,
            $currentState === $pendingState => self::Pending,
            in_array($currentState, $failedStates, true) => self::Failed,
            default => self::Paid,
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
