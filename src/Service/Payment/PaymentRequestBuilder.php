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

use PensoPay\PrestaShop\Api\Dto\Request\CreatePaymentRequest;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PaymentRequestBuilder
{
    /**
     * @throws \InvalidArgumentException from CreatePaymentRequest, e.g. a zero total or a non-https URL
     */
    public static function build(PaymentInput $input): CreatePaymentRequest
    {
        $currency = strtoupper($input->currency);

        return new CreatePaymentRequest(
            amount: MinorUnits::fromDecimal($input->total, $currency),
            currency: $currency,
            orderId: OrderReference::build($input->cartId, $input->attempt, $input->random),
            locale: WindowLocale::fromPrestaShop($input->locale),
            methods: [$input->method],
            successUrl: $input->successUrl,
            cancelUrl: $input->cancelUrl,
            callbackUrl: $input->callbackUrl,
            billingAddress: $input->billingAddress,
            shippingAddress: $input->shippingAddress,
        );
    }
}
