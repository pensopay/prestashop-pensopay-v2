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

namespace PensoPay\PrestaShop\Api\Dto;

use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * PaymentResponse. Amounts are in minor units. The order's customer addresses are deliberately not mapped.
 */
final class Payment
{
    private const REQUIRED_INT_FIELDS = ['id', 'amount', 'captured', 'refunded'];

    private const REQUIRED_STRING_FIELDS = ['state', 'currency', 'order_id', 'link'];

    private const OPTIONAL_STRING_FIELDS = ['reference', 'created_at'];

    private const OPTIONAL_BOOL_FIELDS = ['testmode', 'autocapture'];

    /**
     * @param PaymentState|null $state null for a state this version doesn't know; see $stateRaw
     * @param array<string, string> $variables
     */
    public function __construct(
        public readonly int $id,
        public readonly ?PaymentState $state,
        public readonly string $stateRaw,
        public readonly int $amount,
        public readonly int $captured,
        public readonly int $refunded,
        public readonly int $cardFee,
        public readonly string $currency,
        public readonly string $orderId,
        public readonly string $link,
        public readonly ?string $reference,
        public readonly ?bool $testmode,
        public readonly ?bool $autocapture,
        public readonly array $variables,
        public readonly ?string $method,
        public readonly ?string $brand,
        public readonly ?string $createdAt,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedResponseException
     */
    public static function fromArray(array $data): self
    {
        $error = self::findInvalidField($data);
        if ($error !== null) {
            // $data holds customer addresses, and PHP 8.1 traces show the parameter's current value.
            $data = [];
            throw UnexpectedResponseException::invalidBody($error);
        }

        /** @var array<string, string> $variables */
        $variables = $data['variables'] ?? [];

        return new self(
            $data['id'],
            PaymentState::tryFrom($data['state']),
            $data['state'],
            $data['amount'],
            $data['captured'],
            $data['refunded'],
            $data['card_fee'] ?? 0,
            $data['currency'],
            $data['order_id'],
            $data['link'],
            $data['reference'] ?? null,
            $data['testmode'] ?? null,
            $data['autocapture'] ?? null,
            $variables,
            $data['payment_details']['method'] ?? null,
            $data['payment_details']['brand'] ?? null,
            $data['created_at'] ?? null,
        );
    }

    // Capture may include the card fee, per the API's capture default. States as in the API's allowed actions.
    public function capturableAmount(): int
    {
        if ($this->state !== PaymentState::Authorized && $this->state !== PaymentState::Captured) {
            return 0;
        }

        return max(0, $this->amount + $this->cardFee - $this->captured);
    }

    public function refundableAmount(): int
    {
        if ($this->state !== PaymentState::Captured && $this->state !== PaymentState::Refunded) {
            return 0;
        }

        return max(0, $this->captured - $this->refunded);
    }

    // Independent of state: a refunded payment may have been only partly captured.
    public function isFullyCaptured(): bool
    {
        return $this->captured > 0 && $this->captured >= $this->amount + $this->cardFee;
    }

    /**
     * Returns instead of throwing, so the exception is created in a frame that no longer holds $data.
     *
     * @param array<mixed> $data
     */
    private static function findInvalidField(array $data): ?string
    {
        foreach (self::REQUIRED_INT_FIELDS as $field) {
            if (!isset($data[$field]) || !is_int($data[$field])) {
                return sprintf('Payment field "%s" is missing or not an integer.', $field);
            }
        }

        foreach (self::REQUIRED_STRING_FIELDS as $field) {
            if (!isset($data[$field]) || !is_string($data[$field])) {
                return sprintf('Payment field "%s" is missing or not a string.', $field);
            }
        }

        if (isset($data['card_fee']) && !is_int($data['card_fee'])) {
            return 'Payment field "card_fee" is not an integer.';
        }

        foreach (self::OPTIONAL_STRING_FIELDS as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                return sprintf('Payment field "%s" is not a string.', $field);
            }
        }

        foreach (self::OPTIONAL_BOOL_FIELDS as $field) {
            if (isset($data[$field]) && !is_bool($data[$field])) {
                return sprintf('Payment field "%s" is not a boolean.', $field);
            }
        }

        if (isset($data['variables'])) {
            if (!is_array($data['variables'])) {
                return 'Payment field "variables" is not an object.';
            }
            foreach ($data['variables'] as $key => $value) {
                if (!is_string($key) || !is_string($value)) {
                    return 'Payment field "variables" does not map strings to strings.';
                }
            }
        }

        if (isset($data['payment_details'])) {
            if (!is_array($data['payment_details'])) {
                return 'Payment field "payment_details" is not an object.';
            }
            foreach (['method', 'brand'] as $field) {
                if (isset($data['payment_details'][$field]) && !is_string($data['payment_details'][$field])) {
                    return sprintf('Payment field "payment_details.%s" is not a string.', $field);
                }
            }
        }

        return null;
    }
}
