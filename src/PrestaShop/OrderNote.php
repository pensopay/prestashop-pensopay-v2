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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A private message on an order: the merchant sees it in the back office, the customer never does.
 */
final class OrderNote
{
    /**
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    public function add(\Order $order, string $text): void
    {
        $message = new \Message();
        $message->id_order = (int) $order->id;
        $message->id_cart = (int) $order->id_cart;
        $message->id_customer = (int) $order->id_customer;
        $message->message = $text;
        $message->private = true;

        if (!$message->add()) {
            throw new \RuntimeException('Could not add note to order ' . (int) $order->id);
        }
    }
}
