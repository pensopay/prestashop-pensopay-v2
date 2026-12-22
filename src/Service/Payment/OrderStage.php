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
 * How far an order has come, as far as payment callbacks care. OrderTransition decides which callbacks may move it.
 */
enum OrderStage: string
{
    case Authorized = 'authorized';
    // Payment accepted, or processing in progress.
    case Captured = 'captured';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
    // "On backorder", paid or not: core sets it instead of authorized when a product is out of stock.
    case Backorder = 'backorder';
    // Shipped or delivered.
    case Shipped = 'shipped';
    // "Payment review needed", or a state the merchant set by hand: never moved automatically.
    case Other = 'other';

    /**
     * @param array<string, int[]> $stateIds case value => the order state IDs in that stage, e.g. ['shipped' => [4, 5]]
     */
    public static function of(int $stateId, array $stateIds): self
    {
        foreach ($stateIds as $stage => $ids) {
            if (in_array($stateId, $ids, true)) {
                return self::tryFrom($stage) ?? self::Other;
            }
        }

        return self::Other;
    }
}
