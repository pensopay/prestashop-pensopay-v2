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
 * Puts a copy of an ordered cart back in the session, so the customer can retry with a new order.
 * The original cart is never reused: it already has an order.
 */
final class CartRestorer
{
    public function __construct(private readonly \Context $context)
    {
    }

    /**
     * @throws \RuntimeException
     */
    public function restore(\Cart $cart): \Cart
    {
        $copy = $cart->duplicate();
        if (!is_array($copy) || !$copy['success'] || !$copy['cart'] instanceof \Cart) {
            throw new \RuntimeException('Could not copy cart ' . (int) $cart->id);
        }

        $newCart = $copy['cart'];
        $cookie = $this->context->cookie;
        if (!$cookie instanceof \Cookie) {
            throw new \RuntimeException('No cookie in context');
        }
        // The copy keeps id_customer and id_guest, so this works for guests too.
        // Cookie values are magic properties; __set() tells PHPStan so.
        $cookie->__set('id_cart', (int) $newCart->id);
        $cookie->write();
        $this->context->cart = $newCart;

        return $newCart;
    }
}
