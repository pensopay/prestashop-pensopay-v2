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
 * Settings the API client needs for every request.
 *
 * Holds the merchant's API key, so it must never show up in debug output,
 * logs or serialized data:
 * - var_dump() and print_r() go through __debugInfo(), which masks the key.
 * - serialize() is refused, so the key can never end up in a cache or session.
 * - On PHP 8.2+, #[\SensitiveParameter] removes the key from stack traces.
 *
 * TLS certificate verification is always on. On purpose, there is no setting to turn it off.
 */
final class ClientConfig
{
    public const DEFAULT_BASE_URL = 'https://api.pensopay.com/' . ApiVersion::VERSION;

    public const DEFAULT_TIMEOUT = 10.0;

    /**
     * Number of characters at the end of the key that debug output may show,
     * so support can tell which key is configured.
     */
    private const VISIBLE_KEY_CHARS = 4;

    /**
     * Keys this short or shorter are fully masked, so the visible part is never most of the key.
     */
    private const MIN_KEY_LENGTH_FOR_HINT = 16;

    private readonly string $apiKey;

    private readonly string $baseUrl;

    private readonly float $timeout;

    /**
     * @param string $apiKey merchant API key, sent as a Bearer token
     * @param Environment $environment live or test, decides the testmode flag on payments
     * @param string $baseUrl API base URL, for internal use (development or staging API) only
     * @param float $timeout seconds to wait for the API before giving up
     *
     * @throws \InvalidArgumentException when the key is empty, the base URL is not
     *                                   an https URL, or the timeout is not positive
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

    /**
     * Base URL without a trailing slash, for example "https://api.pensopay.com/v2".
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getTimeout(): float
    {
        return $this->timeout;
    }

    /**
     * The key with all but its last few characters replaced, for debug output and support.
     */
    public function getMaskedApiKey(): string
    {
        if (strlen($this->apiKey) <= self::MIN_KEY_LENGTH_FOR_HINT) {
            return '****';
        }

        return '****' . substr($this->apiKey, -self::VISIBLE_KEY_CHARS);
    }

    /**
     * Used by var_dump() and print_r().
     *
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

    /**
     * Serializing would write the plain API key to wherever the string goes
     * (cache, session, database), so it is not allowed. Build a new config instead.
     *
     * @return never
     */
    public function __serialize(): array
    {
        throw new \LogicException(self::class . ' cannot be serialized, because it contains the API key.');
    }

    /**
     * @param array<mixed> $data
     *
     * @return never
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException(self::class . ' cannot be unserialized.');
    }

    /**
     * @throws \InvalidArgumentException
     */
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

        // Credentials in the URL would be sent alongside the Bearer token and could leak through
        // the URL in error messages. A query or fragment would break the paths appended to it.
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('The API base URL must not contain credentials, a query or a fragment.');
        }

        return $baseUrl;
    }
}
