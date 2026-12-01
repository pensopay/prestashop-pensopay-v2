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
use PensoPay\PrestaShop\Api\SecretMask;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * GET /account. Holds the callback-signing private key: masked in dumps, never in toArray() or serialized.
 */
final class Account
{
    // The schema doesn't mark required fields. Optional ones may be missing or null, never another type.
    private const REQUIRED_STRING_FIELDS = ['name'];

    private const OPTIONAL_STRING_FIELDS = [
        'display_name',
        'display_locale',
        'company',
        'vat_number',
        'url',
        'version',
        'email',
        'private_key',
    ];

    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?string $displayName,
        public readonly ?string $displayLocale,
        public readonly ?string $company,
        public readonly ?string $vatNumber,
        public readonly ?string $url,
        public readonly ?string $version,
        public readonly ?string $email,
        #[\SensitiveParameter] private readonly ?string $privateKey,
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
            // $data holds private_key, and PHP 8.1 traces show the parameter's current value.
            $data = [];
            throw UnexpectedResponseException::invalidBody($error);
        }

        return new self(
            $data['id'],
            $data['name'],
            self::optionalString($data, 'display_name'),
            self::optionalString($data, 'display_locale'),
            self::optionalString($data, 'company'),
            self::optionalString($data, 'vat_number'),
            self::optionalString($data, 'url'),
            self::optionalString($data, 'version'),
            self::optionalString($data, 'email'),
            self::optionalString($data, 'private_key'),
        );
    }

    // Only for verifying callback signatures. Never log or output it.
    public function getPrivateKey(): ?string
    {
        return $this->privateKey;
    }

    public function hasPrivateKey(): bool
    {
        return $this->privateKey !== null && $this->privateKey !== '';
    }

    /**
     * Without the private key.
     *
     * @return array{id: int, name: string, display_name: string|null, display_locale: string|null,
     *     company: string|null, vat_number: string|null, url: string|null, version: string|null,
     *     email: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->displayName,
            'display_locale' => $this->displayLocale,
            'company' => $this->company,
            'vat_number' => $this->vatNumber,
            'url' => $this->url,
            'version' => $this->version,
            'email' => $this->email,
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    public function __debugInfo(): array
    {
        return $this->toArray() + ['private_key' => SecretMask::mask($this->privateKey)];
    }

    public function __serialize(): array
    {
        throw new \LogicException(self::class . ' cannot be serialized, because it contains the private key.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException(self::class . ' cannot be unserialized.');
    }

    /**
     * Returns instead of throwing, so the exception is created in a frame that no longer holds $data.
     *
     * @param array<mixed> $data
     */
    private static function findInvalidField(array $data): ?string
    {
        if (!array_key_exists('id', $data) || !is_int($data['id'])) {
            return 'Account field "id" is missing or not an integer.';
        }

        foreach (self::REQUIRED_STRING_FIELDS as $field) {
            if (!array_key_exists($field, $data) || !is_string($data[$field])) {
                return sprintf('Account field "%s" is missing or not a string.', $field);
            }
        }

        foreach (self::OPTIONAL_STRING_FIELDS as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                // No value in the message: private_key is a secret.
                return sprintf('Account field "%s" is not a string.', $field);
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $data
     */
    private static function optionalString(array $data, string $field): ?string
    {
        $value = $data[$field] ?? null;

        return is_string($value) ? $value : null;
    }
}
