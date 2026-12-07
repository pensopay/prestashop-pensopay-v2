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

namespace PensoPay\PrestaShop\Service\Checkout;

use PensoPay\PrestaShop\Api\Dto\PaymentMethods;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Decides which payment methods to show at checkout.
 */
final class PaymentRestrictions
{
    /**
     * @param \Closure(): PaymentMethods $available called only when every gate passes
     *
     * @return list<string> methods to show, in catalog order; empty when pensopay should not be offered
     */
    public function allowedMethods(CheckoutContext $context, \Closure $available): array
    {
        if (!$this->isCheckoutAllowed($context)) {
            return [];
        }

        $available = $available();

        return array_values(array_filter(
            MethodCatalog::methods(),
            static fn (string $method): bool => in_array($method, $context->enabledMethods, true) && $available->has($method)
        ));
    }

    private function isCheckoutAllowed(CheckoutContext $context): bool
    {
        return $context->moduleActive
            && $context->hasApiKey
            && $context->currencyAllowed
            && $context->countryAllowed
            && $context->carrierAllowed
            && ($context->minAmount === null || $context->cartTotal >= $context->minAmount)
            && ($context->maxAmount === null || $context->cartTotal <= $context->maxAmount);
    }
}
