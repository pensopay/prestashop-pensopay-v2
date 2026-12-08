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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What PaymentGuard needs to know about the cart, read from PrestaShop by the caller.
 */
final class PaymentCheck
{
    /**
     * @param bool $hasAddresses both delivery and invoice address set and loadable
     * @param bool $moduleAuthorized listed by Module::getPaymentModules() for this shop
     * @param string $method from the query string, so untrusted
     */
    public function __construct(
        public readonly bool $cartLoaded,
        public readonly bool $hasProducts,
        public readonly bool $hasCustomer,
        public readonly bool $hasAddresses,
        public readonly bool $ownedByCustomer,
        public readonly bool $orderExists,
        public readonly bool $moduleAuthorized,
        public readonly string $method,
    ) {
    }
}
