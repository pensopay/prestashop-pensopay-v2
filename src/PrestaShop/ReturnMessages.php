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
 * Customer messages after the payment window. Kept in src/ so TranslationsTest checks them.
 */
final class ReturnMessages
{
    public function __construct(private readonly \Context $context)
    {
    }

    // Also for a wrong key, so the message reveals nothing about other carts.
    public function cartNotFound(): string
    {
        return $this->context->getTranslator()->trans('Your cart could not be found or is incomplete. Please check your cart and try again.', [], 'Modules.Pensopay.Shop');
    }

    public function paymentCancelled(): string
    {
        return $this->context->getTranslator()->trans('Payment was cancelled.', [], 'Modules.Pensopay.Shop');
    }

    public function paymentFailed(): string
    {
        return $this->context->getTranslator()->trans('Payment failed, please try again or choose another payment method.', [], 'Modules.Pensopay.Shop');
    }

    public function processing(): string
    {
        return $this->context->getTranslator()->trans('Processing your payment…', [], 'Modules.Pensopay.Shop');
    }

    public function processingTimeout(): string
    {
        return $this->context->getTranslator()->trans('Your payment was received and your order is being processed. You will receive a confirmation email.', [], 'Modules.Pensopay.Shop');
    }
}
