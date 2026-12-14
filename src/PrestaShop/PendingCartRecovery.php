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
 * Browser back from the payment window skips the cancel URL, and core drops the session cart because it has an order.
 * This sends the customer to the cancel page instead, so back works exactly like the cancel button.
 */
final class PendingCartRecovery
{
    // The cookie is encrypted, and the cancel page still checks the cart against the session customer's secure key.
    // CartRestorer removes it once the cart is back.
    public const COOKIE_KEY = 'pensopay_pending_cart';

    public function __construct(
        private readonly \PaymentModule $module,
        private readonly \Context $context,
    ) {
    }

    /**
     * Called just before the customer is sent to the payment window.
     */
    public function remember(\Cart $cart): void
    {
        $cookie = $this->context->cookie;
        if ($cookie instanceof \Cookie) {
            $cookie->__set(self::COOKIE_KEY, (int) $cart->id);
            $cookie->write();
        }
    }

    /**
     * actionFrontControllerInitAfter: the cancel page URL when this page should recover a dropped cart.
     */
    public function cancelUrlFor(\FrontController $controller): ?string
    {
        // Not AJAX, e.g. add to cart: it would get the cancel page's redirect instead of its JSON.
        if ($controller->ajax || \Tools::getIsset('ajax')) {
            return null;
        }

        // The payment page too: a checkout page restored from the browser cache posts there with the dropped cart.
        $isPaymentPage = $controller instanceof \ModuleFrontController
            && $controller->module->name === $this->module->name
            && \Dispatcher::getInstance()->getController() === 'payment';
        if (!$isPaymentPage && !in_array($controller->php_self, ['cart', 'order'], true)) {
            return null;
        }

        return $this->cancelUrl();
    }

    /**
     * Only redirects; the cancel page does the work. Doing it here and then rendering the checkout in the same
     * request made that response heavy enough to fail behind a proxy (502).
     *
     * @return string|null the cancel page URL, or null when there is nothing to recover
     */
    public function cancelUrl(): ?string
    {
        $cookie = $this->context->cookie;
        $link = $this->context->link;
        $customer = $this->context->customer;
        if (!$cookie instanceof \Cookie || !$link instanceof \Link || !$customer instanceof \Customer) {
            return null;
        }

        $cartId = (int) $cookie->__get(self::COOKIE_KEY);
        if ($cartId <= 0 || (new CartRestorer($this->context))->hasUsableCart()) {
            return null;
        }

        // Once only, so a cancel page that can't restore the cart never sends the customer back here in a loop.
        $cookie->__unset(self::COOKIE_KEY);
        $cookie->write();

        return $link->getModuleLink((string) $this->module->name, 'cancel', [
            'id_cart' => $cartId,
            'key' => (string) $customer->secure_key,
        ], true);
    }
}
