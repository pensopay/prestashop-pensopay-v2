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

namespace PensoPay\PrestaShop\Api\Log;

use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Api\SecretMask;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Removes secrets and customer data before anything is logged. Masks by key at any depth,
 * and redacts the API key from every string it returns.
 */
final class LogMasker
{
    private const SECRET_KEYS = ['authorization', 'api_key', 'private_key', 'pensopay-signature', 'signature'];

    private const MAX_DEPTH = 32;

    public function __construct(private readonly ClientConfig $config)
    {
    }

    /**
     * Non-JSON bodies (e.g. a proxy's HTML error page) are reduced to their length: their content is unknown.
     */
    public function body(string $body): string
    {
        if ($body === '') {
            return '';
        }

        try {
            $data = json_decode($body, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }

        if (!is_array($data)) {
            return sprintf('[non-JSON body, %d bytes]', strlen($body));
        }

        $json = json_encode($this->walk($data), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return $this->config->redact((string) $json);
    }

    /**
     * @param array<string, string|list<string>> $headers
     *
     * @return array<string, mixed>
     */
    public function headers(array $headers): array
    {
        return $this->walk($headers);
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function walk(array $data): array
    {
        foreach ($data as $key => $value) {
            $name = strtolower((string) $key);

            if ($value !== null && (in_array($name, self::SECRET_KEYS, true) || in_array($name, Address::PERSONAL_FIELDS, true))) {
                $data[$key] = SecretMask::MASK;
            } elseif (is_array($value)) {
                $data[$key] = $this->walk($value);
            } elseif (is_string($value)) {
                $data[$key] = $this->config->redact($value);
            }
        }

        return $data;
    }
}
