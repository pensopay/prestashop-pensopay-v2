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

namespace PensoPay\PrestaShop\Api\Callback;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A callback body, read only after SignatureVerifier accepted it.
 * https://docs.pensopay.com/reference/callback.md
 */
final class Callback
{
    /**
     * @param string $type e.g. payment, recurring or mandate
     * @param string $action the event without its type prefix, e.g. authorized for payment.authorized
     * @param array<mixed> $resource the payment in API format; Payment::fromArray() reads it
     * @param string $bodyHash sha256 of the raw body: pensopay sends no event ID, and a redelivery has the same body
     */
    public function __construct(
        public readonly string $type,
        public readonly string $action,
        public readonly int $resourceId,
        public readonly array $resource,
        public readonly string $bodyHash,
    ) {
    }

    /**
     * @throws InvalidCallbackException
     */
    public static function fromJson(string $rawBody): self
    {
        $data = json_decode($rawBody, true);
        $error = self::findInvalidField($data);
        if ($error !== null) {
            // The resource holds customer addresses, and PHP 8.1 traces show the variable's current value.
            $data = null;
            throw new InvalidCallbackException($error);
        }

        /** @var array{type: string, event: string, resource_id: int, resource: array<mixed>} $valid */
        $valid = $data;

        return new self(
            $valid['type'],
            substr($valid['event'], strlen($valid['type']) + 1),
            $valid['resource_id'],
            $valid['resource'],
            hash('sha256', $rawBody),
        );
    }

    /**
     * Returns instead of throwing, so the exception is created in a frame that no longer holds $data.
     */
    private static function findInvalidField(mixed $data): ?string
    {
        if (!is_array($data)) {
            return 'Callback body is not a JSON object.';
        }

        foreach (['type', 'event'] as $field) {
            if (!isset($data[$field]) || !is_string($data[$field]) || $data[$field] === '') {
                return sprintf('Callback field "%s" is missing or not a string.', $field);
            }
        }

        // event is "<type>.<action>", e.g. recurring.refunded.
        if (!str_starts_with($data['event'], $data['type'] . '.') || $data['event'] === $data['type'] . '.') {
            return 'Callback field "event" does not match its type.';
        }

        if (!isset($data['resource_id']) || !is_int($data['resource_id'])) {
            return 'Callback field "resource_id" is missing or not an integer.';
        }

        if (!isset($data['resource']) || !is_array($data['resource'])) {
            return 'Callback field "resource" is missing or not an object.';
        }

        return null;
    }
}
