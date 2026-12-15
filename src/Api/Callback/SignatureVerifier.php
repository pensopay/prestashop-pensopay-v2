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

use PensoPay\PrestaShop\Api\SecretMask;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Checks the Pensopay-Signature header: lowercase hex HMAC-SHA256 of the raw body, keyed with the account's private key.
 * Holds the private key: masked in dumps, never serializable.
 */
final class SignatureVerifier
{
    public const HEADER = 'Pensopay-Signature';

    private readonly string $privateKey;

    public function __construct(#[\SensitiveParameter] string $privateKey)
    {
        $this->privateKey = trim($privateKey);
        // PHP 8.1 ignores #[\SensitiveParameter]; traces show the parameter's current value.
        $privateKey = '';
    }

    /**
     * Pass the body exactly as received (file_get_contents('php://input')): re-encoded JSON won't match.
     * No private key, or a missing or empty signature, is always invalid.
     */
    public function isValid(string $rawBody, ?string $signature): bool
    {
        $signature = trim((string) $signature);
        if ($this->privateKey === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $this->privateKey), $signature);
    }

    public function hasPrivateKey(): bool
    {
        return $this->privateKey !== '';
    }

    /**
     * @return array<string, string|null>
     */
    public function __debugInfo(): array
    {
        return ['privateKey' => SecretMask::mask($this->privateKey)];
    }

    // Would write the plain key to a cache, session or database.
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
}
