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

use PensoPay\PrestaShop\Api\Dto\Request\Address;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What PaymentRequestBuilder needs, read from the cart on the server by the caller. Never from the request.
 */
final class PaymentInput
{
    /**
     * @param float $total cart total with tax and shipping, in the cart currency
     * @param string $reference from PaymentIdBuilder, sent as the pensopay order_id; later the order reference
     * @param string $locale PrestaShop language locale, e.g. "da-DK"
     */
    public function __construct(
        public readonly float $total,
        public readonly string $currency,
        public readonly string $reference,
        public readonly string $locale,
        public readonly Address $billingAddress,
        public readonly Address $shippingAddress,
        public readonly string $successUrl,
        public readonly string $cancelUrl,
        public readonly string $callbackUrl,
        public readonly string $method,
    ) {
    }
}
