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
 * A return or cancel request whose cart ID and secure key matched.
 */
final class VerifiedReturn
{
    /**
     * @param \Order|null $order null when no order was created for the cart
     */
    public function __construct(
        public readonly \Cart $cart,
        public readonly \Customer $customer,
        public readonly ?\Order $order,
    ) {
    }

    /**
     * Core's order-confirmation page checks key and id_module against the order, so build it only here.
     *
     * @return string|null null when the cart has no order
     */
    public function confirmationUrl(\Link $link, int $moduleId): ?string
    {
        if ($this->order === null) {
            return null;
        }

        return $link->getPageLink('order-confirmation', true, null, [
            'id_cart' => (int) $this->cart->id,
            'id_module' => $moduleId,
            'id_order' => (int) $this->order->id,
            'key' => (string) $this->order->secure_key,
        ]);
    }
}
