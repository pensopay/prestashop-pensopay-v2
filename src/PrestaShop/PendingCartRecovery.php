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

use PensoPay\PrestaShop\Service\Payment\CancelAction;
use PensoPay\PrestaShop\Service\Payment\OrderStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Browser back from the payment window skips the cancel URL, and core drops the session cart because it has an order.
 * This treats that visit like a cancel, so the customer gets their cart back.
 */
final class PendingCartRecovery
{
    // The cookie is encrypted, and the cart is still checked against the session customer's secure key.
    private const COOKIE_KEY = 'pensopay_pending_cart';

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
     * Does nothing unless the session has no usable cart and the remembered order still awaits payment.
     * Redirects to the confirmation page when the payment went through after all.
     *
     * @param bool $showMessage false where the page goes on to start a new payment right away
     */
    public function recover(\FrontController $controller, bool $showMessage): void
    {
        $cookie = $this->context->cookie;
        $link = $this->context->link;
        $customer = $this->context->customer;
        if (!$cookie instanceof \Cookie || !$link instanceof \Link || !$customer instanceof \Customer) {
            return;
        }

        $cartId = (int) $cookie->__get(self::COOKIE_KEY);
        if ($cartId <= 0 || (new CartRestorer($this->context))->hasUsableCart()) {
            return;
        }

        // Once only: whatever happens below, a later visit must not act on the same cart again.
        $cookie->__unset(self::COOKIE_KEY);
        $cookie->write();

        try {
            $verified = (new ReturnRequestVerifier())->verify($cartId, (string) $customer->secure_key);
            $order = $verified?->order;
            if ($verified === null || $order === null || $order->module !== $this->module->name || OrderStatusReader::of($order) !== OrderStatus::Pending) {
                return;
            }

            $action = (new CancelHandler($this->module, $this->context))->handle($verified, $order);
        } catch (\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not recover cart after browser back from pensopay', [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'cart' => $cartId,
            ]);

            return;
        }

        $confirmationUrl = $verified->confirmationUrl($link, (int) $this->module->id);
        if ($action === CancelAction::Confirmation && $confirmationUrl !== null) {
            \Tools::redirect($confirmationUrl);

            return;
        }

        if ($showMessage) {
            $messages = new ReturnMessages($this->context);
            $controller->errors[] = $action === CancelAction::RestoreFailed ? $messages->paymentFailed() : $messages->paymentCancelled();
        }
    }
}
