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

use PensoPay\PrestaShop\Service\Payment\OrderStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OrderStatusReader
{
    /**
     * @throws \RuntimeException when the pending state is not installed
     */
    public static function of(?\Order $order): OrderStatus
    {
        return OrderStatus::fromOrderState(
            $order !== null ? (int) $order->getCurrentState() : null,
            OrderStates::id(OrderStates::PENDING),
            [(int) \Configuration::get('PS_OS_CANCELED'), (int) \Configuration::get('PS_OS_ERROR')]
        );
    }
}
