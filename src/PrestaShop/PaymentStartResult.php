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
 * Either a URL to redirect to (the payment window, or the return page when an earlier attempt was already paid)
 * or a translated message for the customer.
 */
final class PaymentStartResult
{
    private function __construct(
        public readonly ?string $paymentUrl,
        public readonly ?string $error,
    ) {
    }

    public static function redirect(string $paymentUrl): self
    {
        return new self($paymentUrl, null);
    }

    public static function failed(string $error): self
    {
        return new self(null, $error);
    }
}
