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
    private InMemoryEventLog $events;
    private MemoryLogger $logger;

    protected function setUp(): void
    {
        $this->handler = new RecordingHandler();
        $this->events = new InMemoryEventLog();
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
        self::assertSame(401, $this->processor(privateKey: '')->process('POST', self::BODY, self::sign(self::BODY)));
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
        self::assertSame([], $this->events->results);
        self::assertSame($level, $this->logger->entries[0]['level'] ?? null);
    }

    public function testProcessesRepeatedCallbackOnce(): void
    {
        self::assertSame(200, $this->process('POST', self::BODY, self::sign(self::BODY)));
        self::assertSame(200, $this->process('POST', self::BODY, self::sign(self::BODY)));
        self::assertCount(1, $this->handler->handled);
        self::assertSame(['processed'], array_values($this->events->results));
    }

    public function testRetriesFailedCallback(): void
    {
        $flaky = new class implements CallbackHandler {
            public int $calls = 0;

            public function handle(Callback $callback): void
            {
                if (++$this->calls === 1) {
                    throw new \RuntimeException('database unavailable');
                }
            }
        };
        $processor = $this->processor($flaky);

        self::assertSame(500, $processor->process('POST', self::BODY, self::sign(self::BODY)));
        self::assertSame('database unavailable', $this->logger->entries[0]['context']['message'] ?? null);
        self::assertSame(['failed'], array_values($this->events->results));

        self::assertSame(200, $processor->process('POST', self::BODY, self::sign(self::BODY)));
        self::assertSame(2, $flaky->calls);
        self::assertSame(['processed'], array_values($this->events->results));
    }

    public function testAnswersServerErrorWhenClaimFails(): void
    {
        $this->events->failOnClaim = true;

        self::assertSame(500, $this->process('POST', self::BODY, self::sign(self::BODY)));
        self::assertSame([], $this->handler->handled);
    }

    private function process(string $method, string $body, ?string $signature): int
    {
        return $this->processor()->process($method, $body, $signature);
    }

    private function processor(?CallbackHandler $handler = null, string $privateKey = self::PRIVATE_KEY): CallbackProcessor
    {
        return new CallbackProcessor(
            new SignatureVerifier($privateKey),
            new CallbackDispatcher(['payment' => ['authorized' => $handler ?? $this->handler]]),
            $this->events,
            $this->logger
        );
    }

    // SignatureVerifierTest pins the algorithm to a precomputed value; here we only need valid signatures.
    private static function sign(string $body): string
    {
        return hash_hmac('sha256', $body, self::PRIVATE_KEY);
    }
}
