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

namespace PensoPay\PrestaShop\Api;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Holds the API key: masked in dumps, never serializable.
 * There is deliberately no option to disable TLS verification.
 */
final class ClientConfig
{
    public const DEFAULT_BASE_URL = 'https://api.pensopay.com/' . ApiVersion::VERSION;

    public const DEFAULT_TIMEOUT = 10.0;

    private readonly string $apiKey;

    private readonly string $baseUrl;

    private readonly float $timeout;

    /**
     * @param string $baseUrl override for internal use (staging), not a merchant setting
     *
     * @throws \InvalidArgumentException
     */
    public function __construct(
        #[\SensitiveParameter] string $apiKey,
        private readonly Environment $environment,
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = self::DEFAULT_TIMEOUT,
    ) {
        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            throw new \InvalidArgumentException('The pensopay API key is empty.');
        }

        // Symfony rejects these too, but puts the whole key in its exception message.
        if (preg_match('/[^\x21-\x7E]/', $apiKey)) {
            throw new \InvalidArgumentException('The pensopay API key contains spaces or invalid characters.');
        }

        if ($timeout <= 0) {
            throw new \InvalidArgumentException('The API timeout must be greater than 0 seconds.');
        }

        $this->apiKey = $apiKey;
        $this->baseUrl = self::normalizeBaseUrl($baseUrl);
        $this->timeout = $timeout;
    }

    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    public function getEnvironment(): Environment
    {
        return $this->environment;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getTimeout(): float
    {
        return $this->timeout;
    }

    public function getMaskedApiKey(): string
    {
        return (string) SecretMask::mask($this->apiKey);
    }

    /**
     * Pass this object, not the key, to error handling: on PHP 8.1 a string argument shows up in stack traces.
     */
    public function redact(string $text): string
    {
        return str_replace($this->apiKey, SecretMask::MASK, $text);
    }

    /**
     * @return array<string, string|float>
     */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => $this->getMaskedApiKey(),
            'environment' => $this->environment->value,
            'baseUrl' => $this->baseUrl,
            'timeout' => $this->timeout,
        ];
    }

    // Would write the plain key to a cache, session or database.
    public function __serialize(): array
    {
        throw new \LogicException(self::class . ' cannot be serialized, because it contains the API key.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException(self::class . ' cannot be unserialized.');
    }

    private static function normalizeBaseUrl(string $baseUrl): string
    {
        $baseUrl = rtrim(trim($baseUrl), '/');
        $parts = parse_url($baseUrl);

        if ($parts === false || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            throw new \InvalidArgumentException(sprintf('The API base URL "%s" is not a valid URL.', $baseUrl));
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new \InvalidArgumentException(sprintf('The API base URL "%s" must use https.', $baseUrl));
        }

        // Credentials would leak through URLs in error messages. A query or fragment breaks appended paths.
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('The API base URL must not contain credentials, a query or a fragment.');
        }

        return $baseUrl;
    }
}
