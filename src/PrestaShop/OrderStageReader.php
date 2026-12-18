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
    public static function of(\Order $order): OrderStage
    {
        return OrderStage::of((int) $order->getCurrentState(), [
            OrderStage::Authorized->value => [self::stateId(OrderStates::AUTHORIZED)],
            OrderStage::Captured->value => [self::stateId('PS_OS_PAYMENT')],
            OrderStage::Refunded->value => [self::stateId('PS_OS_REFUND')],
            OrderStage::Cancelled->value => [self::stateId('PS_OS_CANCELED')],
            OrderStage::Shipped->value => [self::stateId('PS_OS_SHIPPING'), self::stateId('PS_OS_DELIVERED')],
        ]);
    }

    private static function stateId(string $key): int
    {
        return (int) \Configuration::get($key);
    }
}
