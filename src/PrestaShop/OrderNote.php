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
        // The order page reads customer_message through the order's thread, not the legacy ps_message table.
        $message = new \CustomerMessage();
        $message->id_customer_thread = $this->threadId($order);
        $message->id_employee = 0;
        $message->message = $text;
        $message->private = true;

        if (!$message->add()) {
            throw new \RuntimeException('Could not add note to order ' . (int) $order->id);
        }
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    private function threadId(\Order $order): int
    {
        $existing = (int) \Db::getInstance()->getValue(
            'SELECT `id_customer_thread` FROM `' . _DB_PREFIX_ . 'customer_thread`'
            . ' WHERE `id_order` = ' . (int) $order->id . ' AND `id_customer` = ' . (int) $order->id_customer
        );
        if ($existing > 0) {
            return $existing;
        }

        $customer = new \Customer((int) $order->id_customer);
        $thread = new \CustomerThread();
        $thread->id_contact = 0;
        $thread->id_customer = (int) $order->id_customer;
        $thread->id_shop = (int) $order->id_shop;
        $thread->id_order = (int) $order->id;
        $thread->id_lang = (int) $order->id_lang;
        $thread->email = (string) $customer->email;
        $thread->status = 'open';
        $thread->token = \Tools::passwdGen(12);

        if (!$thread->add()) {
            throw new \RuntimeException('Could not add message thread to order ' . (int) $order->id);
        }

        return (int) $thread->id;
    }
}
