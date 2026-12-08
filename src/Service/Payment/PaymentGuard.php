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

namespace PensoPay\PrestaShop\Service\Payment;

use PensoPay\PrestaShop\Api\Dto\PaymentMethods;
use PensoPay\PrestaShop\Service\Checkout\CheckoutContext;
use PensoPay\PrestaShop\Service\Checkout\PaymentRestrictions;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Server-side checks before a payment is created. The checkout page can be bypassed, so its restrictions run again here.
 */
final class PaymentGuard
{
    public function __construct(
        private readonly PaymentRestrictions $restrictions = new PaymentRestrictions(),
    ) {
    }

    /**
     * The closures run only once the cart checks pass, since they read the cart and may call the API.
     *
     * @param \Closure(): CheckoutContext $context
     * @param \Closure(): PaymentMethods $available
     *
     * @return PaymentRejection|null null when the payment may be created
     */
    public function check(PaymentCheck $check, \Closure $context, \Closure $available): ?PaymentRejection
    {
        if (!$check->cartLoaded || !$check->hasProducts || !$check->hasCustomer || !$check->hasAddresses) {
            return PaymentRejection::InvalidCart;
        }

        if (!$check->ownedByCustomer) {
            return PaymentRejection::NotOwner;
        }

        if ($check->orderExists) {
            return PaymentRejection::OrderExists;
        }

        if (!$check->moduleAuthorized) {
            return PaymentRejection::NotAvailable;
        }

        $allowed = $this->restrictions->allowedMethods($context(), $available);
        if ($allowed === []) {
            return PaymentRejection::NotAvailable;
        }

        return in_array($check->method, $allowed, true) ? null : PaymentRejection::MethodNotAllowed;
    }
}
