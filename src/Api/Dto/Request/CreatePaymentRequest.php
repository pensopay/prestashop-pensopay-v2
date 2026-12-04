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

namespace PensoPay\PrestaShop\Api\Dto\Request;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Body of POST /payments. Error messages name the field, never the value.
 */
final class CreatePaymentRequest
{
    /**
     * @param int $amount minor units, e.g. 10050 for 100.50 DKK
     * @param list<string>|null $methods
     * @param array<string, string>|null $variables
     *
     * @throws \InvalidArgumentException
     */
    public function __construct(
        public readonly int $amount,
        public readonly string $currency,
        public readonly string $orderId,
        public readonly ?string $locale = null,
        public readonly ?bool $autocapture = null,
        public readonly ?bool $testmode = null,
        public readonly ?array $methods = null,
        public readonly ?string $successUrl = null,
        public readonly ?string $cancelUrl = null,
        public readonly ?string $callbackUrl = null,
        public readonly ?Address $billingAddress = null,
        public readonly ?Address $shippingAddress = null,
        public readonly ?array $variables = null,
    ) {
        if ($amount < 1) {
            throw self::invalid('amount', 'must be at least 1 in minor units');
        }

        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw self::invalid('currency', 'must be a 3-letter uppercase ISO 4217 code');
        }

        if (!preg_match('/^[A-Za-z0-9_-]{1,36}$/', $orderId)) {
            throw self::invalid('order_id', 'must be 1-36 characters of letters, digits, "_" or "-"');
        }

        if ($locale !== null && !preg_match('/^[a-z]{2}_[A-Z]{2}$/', $locale)) {
            throw self::invalid('locale', 'must look like "da_DK"');
        }

        if ($methods !== null && in_array('', $methods, true)) {
            throw self::invalid('methods', 'must not contain empty strings');
        }

        foreach (['success_url' => $successUrl, 'cancel_url' => $cancelUrl, 'callback_url' => $callbackUrl] as $field => $url) {
            if ($url !== null && (!str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false)) {
                throw self::invalid($field, 'must be a valid https:// URL');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $order = array_filter([
            'billing_address' => $this->billingAddress?->isEmpty() === false ? $this->billingAddress->toArray() : null,
            'shipping_address' => $this->shippingAddress?->isEmpty() === false ? $this->shippingAddress->toArray() : null,
        ]);

        return array_filter(
            [
                'amount' => $this->amount,
                'currency' => $this->currency,
                'order_id' => $this->orderId,
                'locale' => $this->locale,
                'autocapture' => $this->autocapture,
                'testmode' => $this->testmode,
                'methods' => $this->methods ?: null,
                'success_url' => $this->successUrl,
                'cancel_url' => $this->cancelUrl,
                'callback_url' => $this->callbackUrl,
                'order' => $order ?: null,
                // An object, so it encodes as {} and never as a JSON list.
                'variables' => $this->variables ? (object) $this->variables : null,
            ],
            static fn ($value): bool => $value !== null
        );
    }

    private static function invalid(string $field, string $rule): \InvalidArgumentException
    {
        return new \InvalidArgumentException(sprintf('Payment field "%s" %s.', $field, $rule));
    }
}
