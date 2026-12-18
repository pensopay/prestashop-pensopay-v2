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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Callback;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Api\Callback\SignatureVerifier;
use PensoPay\PrestaShop\Service\Callback\CallbackDispatcher;
use PensoPay\PrestaShop\Service\Callback\CallbackHandler;
use PensoPay\PrestaShop\Service\Callback\CallbackProcessor;
use PensoPay\PrestaShop\Tests\Unit\Api\Log\MemoryLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CallbackProcessorTest extends TestCase
{
    private const PRIVATE_KEY = 'pk_test_0123456789abcdefPRIVATEwxyz';
    private const BODY = '{"type":"payment","event":"payment.authorized","resource_id":1100000123,"resource":{"order":{"billing_address":{"name":"Jane Doe"}}}}';

    private RecordingHandler $handler;
    private MemoryLogger $logger;

    protected function setUp(): void
    {
        $this->handler = new RecordingHandler();
        $this->logger = new MemoryLogger();
    }

    public function testDispatchesVerifiedCallback(): void
    {
        self::assertSame(200, $this->process('POST', self::BODY, self::sign(self::BODY)));
        self::assertCount(1, $this->handler->handled);
        self::assertSame(1100000123, $this->handler->handled[0]->resourceId);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function badSignatures(): iterable
    {
        yield 'wrong' => [str_repeat('0', 64)];
        yield 'empty' => [''];
        yield 'missing' => [null];
    }

    #[DataProvider('badSignatures')]
    public function testRejectsBadSignature(?string $signature): void
    {
        self::assertSame(401, $this->process('POST', self::BODY, $signature));
        self::assertSame([], $this->handler->handled);
        self::assertCount(1, $this->logger->entries);
        self::assertStringNotContainsString('Jane Doe', (string) json_encode($this->logger->entries));
    }

    public function testRejectsCallbackWithoutConfiguredPrivateKey(): void
    {
        $processor = new CallbackProcessor(
            new SignatureVerifier(''),
            new CallbackDispatcher(['payment' => ['authorized' => $this->handler]]),
            new InMemoryEventLog(),
            $this->logger
        );

        self::assertSame(401, $processor->process('POST', self::BODY, self::sign(self::BODY)));
        self::assertSame([], $this->handler->handled);
        self::assertStringContainsString('no private key', $this->logger->entries[0]['message'] ?? '');
    }

    public function testRejectsOtherMethods(): void
    {
        self::assertSame(405, $this->process('GET', self::BODY, self::sign(self::BODY)));
        self::assertSame([], $this->handler->handled);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ignoredBodies(): iterable
    {
        yield 'unreadable' => ['{"type":"payment"}', 'error'];
        yield 'no handler' => ['{"type":"payout","event":"payout.processed","resource_id":1,"resource":{}}', 'debug'];
    }

    #[DataProvider('ignoredBodies')]
    public function testAnswersOkAndLogsIgnoredCallback(string $body, string $level): void
    {
        $this->logger = new MemoryLogger(debug: true);

        self::assertSame(200, $this->process('POST', $body, self::sign($body)));
        self::assertSame([], $this->handler->handled);
        self::assertSame($level, $this->logger->entries[0]['level'] ?? null);
    }

    public function testAnswersServerErrorWhenHandlerFails(): void
    {
        $failing = new class implements CallbackHandler {
            public function handle(Callback $callback): void
            {
                throw new \RuntimeException('database unavailable');
            }
        };
        $processor = new CallbackProcessor(
            new SignatureVerifier(self::PRIVATE_KEY),
            new CallbackDispatcher(['payment' => ['authorized' => $failing]]),
            new InMemoryEventLog(),
            $this->logger
        );

        self::assertSame(500, $processor->process('POST', self::BODY, self::sign(self::BODY)));
        self::assertSame('database unavailable', $this->logger->entries[0]['context']['message'] ?? null);
    }

    private function process(string $method, string $body, ?string $signature): int
    {
        $processor = new CallbackProcessor(
            new SignatureVerifier(self::PRIVATE_KEY),
            new CallbackDispatcher(['payment' => ['authorized' => $this->handler]]),
            new InMemoryEventLog(),
            $this->logger
        );

        return $processor->process($method, $body, $signature);
    }

    // SignatureVerifierTest pins the algorithm to a precomputed value; here we only need valid signatures.
    private static function sign(string $body): string
    {
        return hash_hmac('sha256', $body, self::PRIVATE_KEY);
    }
}
