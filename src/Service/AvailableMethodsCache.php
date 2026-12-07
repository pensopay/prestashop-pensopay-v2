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

namespace PensoPay\PrestaShop\Service;

use PensoPay\PrestaShop\Api\Dto\PaymentMethods;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Api\PensopayClient;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The account's available methods, cached so checkout does not call GET /methods on every page load.
 */
final class AvailableMethodsCache
{
    public const CONFIG_KEY = 'PENSOPAY_METHODS_CACHE';
    public const TTL = 3600;
    // After a failed fetch, so an outage doesn't add an API timeout to every checkout load.
    public const RETRY_AFTER = 300;

    /** @var \Closure(): int */
    private readonly \Closure $now;

    /**
     * @param string $account fingerprint of the API key and environment; a cache entry from another account is never used
     * @param (\Closure(): int)|null $now
     */
    public function __construct(
        private readonly PensopayClient $client,
        private readonly ConfigStore $store,
        private readonly ApiLogger $logger,
        private readonly string $account,
        ?\Closure $now = null,
    ) {
        $this->now = $now ?? time(...);
    }

    public function get(): PaymentMethods
    {
        $now = ($this->now)();
        $cached = $this->read();

        if ($cached !== null && $cached['expires_at'] > $now) {
            return $cached['methods'];
        }

        try {
            $methods = $this->client->getMethods();
            $this->write($methods, $now + self::TTL);

            return $methods;
        } catch (PensopayException $e) {
            // The client has already logged the request; this records what checkout shows instead.
            $fallback = $cached['methods'] ?? PaymentMethods::fromArray(['methods' => []]);
            $this->logger->error('Could not refresh pensopay payment methods', [
                'fallback' => $cached !== null ? 'stale cache' : 'none',
                'retry_in_seconds' => self::RETRY_AFTER,
            ]);
            $this->write($fallback, $now + self::RETRY_AFTER);

            return $fallback;
        }
    }

    /**
     * @return array{expires_at: int, methods: PaymentMethods}|null null when missing, corrupt or for another account
     */
    private function read(): ?array
    {
        $data = json_decode((string) $this->store->get(self::CONFIG_KEY), true);

        if (!is_array($data) || ($data['account'] ?? null) !== $this->account || !is_int($data['expires_at'] ?? null)) {
            return null;
        }

        try {
            return ['expires_at' => $data['expires_at'], 'methods' => PaymentMethods::fromArray($data)];
        } catch (PensopayException) {
            return null;
        }
    }

    private function write(PaymentMethods $methods, int $expiresAt): void
    {
        $this->store->set(self::CONFIG_KEY, (string) json_encode([
            'account' => $this->account,
            'expires_at' => $expiresAt,
            'methods' => $methods->all(),
        ]));
    }
}
