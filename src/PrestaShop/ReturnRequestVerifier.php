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

use PensoPay\PrestaShop\Service\Payment\SecureKey;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Checks the id_cart and key that PaymentStarter put in the return and cancel URLs.
 */
final class ReturnRequestVerifier
{
    /**
     * @param mixed $cartId raw request value
     * @param mixed $key raw request value
     *
     * @return VerifiedReturn|null null for a missing cart, missing customer or wrong key alike,
     *                             so a request learns nothing about other carts
     */
    public function verify(mixed $cartId, mixed $key): ?VerifiedReturn
    {
        if (!is_numeric($cartId) || (int) $cartId <= 0 || !is_string($key)) {
            return null;
        }

        $cart = new \Cart((int) $cartId);
        if (!\Validate::isLoadedObject($cart) || (int) $cart->id_customer <= 0) {
            return null;
        }

        $customer = new \Customer((int) $cart->id_customer);
        if (!\Validate::isLoadedObject($customer) || !SecureKey::matches((string) $customer->secure_key, $key)) {
            return null;
        }

        $order = \Order::getByCartId((int) $cart->id);

        return new VerifiedReturn($cart, $customer, $order instanceof \Order ? $order : null);
    }
}
