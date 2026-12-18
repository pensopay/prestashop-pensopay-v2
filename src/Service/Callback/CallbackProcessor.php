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

namespace PensoPay\PrestaShop\Service\Callback;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Api\Callback\InvalidCallbackException;
use PensoPay\PrestaShop\Api\Callback\SignatureVerifier;
use PensoPay\PrestaShop\Api\Log\ApiLogger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The callback endpoint's logic, without PrestaShop: verifies, parses and dispatches, and picks the status code.
 * pensopay retries any status outside 2xx, so 200 also means "safely ignored", and only temporary errors get 500.
 */
final class CallbackProcessor
{
    public const OK = 200;
    public const UNAUTHORIZED = 401;
    public const METHOD_NOT_ALLOWED = 405;
    public const SERVER_ERROR = 500;

    public function __construct(
        private readonly SignatureVerifier $verifier,
        private readonly CallbackDispatcher $dispatcher,
        private readonly CallbackEventLog $events,
        private readonly ApiLogger $logger,
    ) {
    }

    /**
     * Never throws: any error becomes a status code.
     *
     * @param string $rawBody the body exactly as received, read before anything parses it
     */
    public function process(string $method, string $rawBody, ?string $signature): int
    {
        if (strtoupper($method) !== 'POST') {
            return self::METHOD_NOT_ALLOWED;
        }

        // Logged apart from a bad signature, so a missing setting isn't mistaken for a forged callback.
        if (!$this->verifier->hasPrivateKey()) {
            $this->logger->error('Rejected pensopay callback: no private key configured');

            return self::UNAUTHORIZED;
        }

        // Nothing in the body is read before this check. The body is never logged: it holds customer addresses.
        if (!$this->verifier->isValid($rawBody, $signature)) {
            $this->logger->error('Rejected pensopay callback with invalid signature', [
                'has_signature' => trim((string) $signature) !== '',
                'body_length' => strlen($rawBody),
            ]);

            return self::UNAUTHORIZED;
        }

        try {
            $callback = Callback::fromJson($rawBody);
        } catch (InvalidCallbackException $e) {
            // A retry sends the same body, so it would fail the same way.
            $this->logger->error('Ignored unreadable pensopay callback', ['message' => $e->getMessage()]);

            return self::OK;
        }

        $context = ['type' => $callback->type, 'action' => $callback->action, 'resource_id' => $callback->resourceId];

        if (!$this->dispatcher->handles($callback)) {
            // Debug, not error: routine events such as payment.authorize_failed have no handler.
            $this->logger->debug('Ignored pensopay callback without handler', $context);

            return self::OK;
        }

        try {
            $claimed = $this->events->claim($callback);
        } catch (\Throwable $e) {
            $this->logFailure('Could not claim pensopay callback, pensopay will retry', $context, $e);

            return self::SERVER_ERROR;
        }

        if (!$claimed) {
            // pensopay redelivers the same body, so a repeat or an overlapping delivery changes nothing.
            $this->logger->debug('Ignored repeated pensopay callback', $context);

            return self::OK;
        }

        try {
            $this->dispatcher->dispatch($callback);
        } catch (\Throwable $e) {
            $this->logFailure('pensopay callback failed, pensopay will retry', $context, $e);
            $this->mark(fn () => $this->events->markFailed($callback), $context);

            return self::SERVER_ERROR;
        }

        // The order change is done, so 200 even if this fails: the row stays processing and a retry can take it over later.
        $this->mark(fn () => $this->events->markProcessed($callback), $context);
        $this->logger->debug('Processed pensopay callback', $context);

        return self::OK;
    }

    /**
     * @param callable(): void $update
     * @param array<string, mixed> $context
     */
    private function mark(callable $update, array $context): void
    {
        try {
            $update();
        } catch (\Throwable $e) {
            $this->logFailure('Could not record pensopay callback result', $context, $e);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function logFailure(string $message, array $context, \Throwable $e): void
    {
        $this->logger->error($message, $context + ['error' => $e::class, 'message' => $e->getMessage()]);
    }
}
