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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What PaymentRestrictions needs to know about the shop and cart, read from PrestaShop by the caller.
 */
final class CheckoutContext
{
    /**
     * @param float $cartTotal in the shop's default currency, like the limits
     * @param float|null $minAmount null = no limit
     * @param float|null $maxAmount null = no limit
     * @param list<string> $enabledMethods
     */
    public function __construct(
        public readonly bool $moduleActive,
        public readonly bool $hasApiKey,
        public readonly bool $currencyAllowed,
        public readonly bool $countryAllowed,
        public readonly bool $carrierAllowed,
        public readonly float $cartTotal,
        public readonly ?float $minAmount,
        public readonly ?float $maxAmount,
        public readonly array $enabledMethods,
    ) {
    }
}
