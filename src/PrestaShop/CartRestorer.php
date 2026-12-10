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
     * The customer still gets a message on failure, only without their cart, so callers go on either way.
     * Does nothing when the session already has a usable cart, e.g. the copy from an earlier visit to the same URL,
     * or when the session belongs to someone else, e.g. the URL was opened in another browser.
     *
     * @param string $reason ends the log message, e.g. "failed pensopay payment"
     */
    public function restoreOrLog(\Cart $cart, string $reason): void
    {
        try {
            $this->restore($cart);
        } catch (\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not restore cart after ' . $reason, [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'cart' => (int) $cart->id,
            ]);
        }
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopException from Cart::duplicate(), e.g. a database error in debug mode
     */
    private function restore(\Cart $cart): void
    {
        // Core keeps a cart's customer in a logged-out session, which would expose their addresses.
        $customer = $this->context->customer;
        if (!$customer instanceof \Customer || (int) $customer->id <= 0 || (int) $customer->id !== (int) $cart->id_customer) {
            return;
        }

        if ($this->hasUsableCart()) {
            return;
        }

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
        // Restored, so browser back must not restore it again. Same write: each write() adds a whole Set-Cookie header.
        $cookie->__unset(PendingCartRecovery::COOKIE_KEY);
        $cookie->write();
        $this->context->cart = $newCart;
    }

    /**
     * Whether the session cart can go to checkout. Checkout redirects an empty cart again and drops the notifications.
     */
    public function hasUsableCart(): bool
    {
        $cart = $this->context->cart;

        return $cart instanceof \Cart && \Validate::isLoadedObject($cart) && !$cart->orderExists() && $cart->nbProducts() > 0;
    }

    public function checkoutUrl(\Link $link): string
    {
        return $this->hasUsableCart()
            ? $link->getPageLink('order', true, null, ['step' => 3])
            : $link->getPageLink('cart', true, null, ['action' => 'show']);
    }
}
