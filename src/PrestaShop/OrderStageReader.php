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

namespace PensoPay\PrestaShop\PrestaShop;

use PensoPay\PrestaShop\Service\Payment\OrderStage;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OrderStageReader
{
    // Stage => configuration keys of its order states. The first is the one an order is moved to.
    private const KEYS = [
        'authorized' => [OrderStates::AUTHORIZED],
        'captured' => ['PS_OS_PAYMENT', 'PS_OS_PREPARATION'],
        'refunded' => ['PS_OS_REFUND'],
        'cancelled' => ['PS_OS_CANCELED'],
        'shipped' => ['PS_OS_SHIPPING', 'PS_OS_DELIVERED'],
        // PrestaShop gives a new order "not paid", even though its payment is authorized.
        'backorder' => ['PS_OS_OUTOFSTOCK_PAID', 'PS_OS_OUTOFSTOCK_UNPAID'],
    ];

    public static function of(\Order $order): OrderStage
    {
        $stateIds = array_map(
            static fn (array $keys): array => array_map(static fn (string $key): int => (int) \Configuration::get($key), $keys),
            self::KEYS
        );

        return OrderStage::of((int) $order->getCurrentState(), $stateIds);
    }

    /**
     * @throws \RuntimeException for a stage with no state of its own, or a state missing from the configuration
     */
    public static function stateId(OrderStage $stage): int
    {
        $key = self::KEYS[$stage->value][0] ?? null;
        $id = $key !== null ? (int) \Configuration::get($key) : 0;
        if ($id <= 0) {
            throw new \RuntimeException('No order state configured for stage ' . $stage->value);
        }

        return $id;
    }
}
