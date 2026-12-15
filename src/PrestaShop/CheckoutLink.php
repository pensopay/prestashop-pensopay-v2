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
 * Where to send a customer whose payment failed or was cancelled. No order was made, so the session cart is unchanged.
 */
final class CheckoutLink
{
    // Checkout redirects an empty or ordered cart again and drops the notifications, so those go to the cart page.
    public static function url(\Context $context, \Link $link): string
    {
        $cart = $context->cart;
        $usable = $cart instanceof \Cart && \Validate::isLoadedObject($cart) && !$cart->orderExists() && $cart->nbProducts() > 0;

        return $usable
            ? $link->getPageLink('order', true, null, ['step' => 3])
            : $link->getPageLink('cart', true, null, ['action' => 'show']);
    }
}
