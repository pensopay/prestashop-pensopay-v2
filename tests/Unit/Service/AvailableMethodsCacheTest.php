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

namespace PensoPay\PrestaShop\Tests\Unit\Service;

use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\Service\AvailableMethodsCache;
use PensoPay\PrestaShop\Tests\Unit\Api\Log\MemoryLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AvailableMethodsCacheTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const KEY = AvailableMethodsCache::CONFIG_KEY;

    private InMemoryConfigStore $store;
    private MemoryLogger $logger;
    private int $calls = 0;

    /** @var list<MockResponse> */
    private array $responses = [];

    protected function setUp(): void
    {
        $this->store = new InMemoryConfigStore();
        $this->logger = new MemoryLogger();
    }

    public function testFreshCacheIsUsedWithoutCallingTheApi(): void
    {
        $this->store->set(self::KEY, self::entry(['mobilepay'], self::NOW + 1));

        self::assertSame(['mobilepay'], $this->cache()->get()->all());
        self::assertSame(0, $this->calls);
    }

    public function testFetchedMethodsAreStoredForTheTtl(): void
    {
        $this->responses = [self::methodsResponse()];

        self::assertSame(['card', 'mobilepay', 'anyday'], $this->cache()->get()->all());
        self::assertSame(['card', 'mobilepay', 'anyday'], $this->cache(self::NOW + AvailableMethodsCache::TTL - 1)->get()->all());
        self::assertSame(1, $this->calls);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableEntries(): iterable
    {
        yield 'expired' => [self::entry(['mobilepay'], self::NOW)];
        yield 'other account' => [self::entry(['mobilepay'], self::NOW + 1, 'other-account')];
        yield 'corrupt' => ['{not json'];
    }

    #[DataProvider('unusableEntries')]
    public function testUnusableEntryIsRefetched(string $stored): void
    {
        $this->store->set(self::KEY, $stored);
        $this->responses = [self::methodsResponse()];

        self::assertSame(['card', 'mobilepay', 'anyday'], $this->cache()->get()->all());
        self::assertSame(1, $this->calls);
    }

    public function testApiErrorFallsBackToStaleMethodsAndBacksOff(): void
    {
        $this->store->set(self::KEY, self::entry(['mobilepay'], self::NOW - 10));
        $this->responses = [self::errorResponse()];

        self::assertSame(['mobilepay'], $this->cache()->get()->all());
        self::assertSame('error', $this->logger->entries[0]['level'] ?? null);

        // Within the retry window the API is not called again.
        self::assertSame(['mobilepay'], $this->cache(self::NOW + AvailableMethodsCache::RETRY_AFTER - 1)->get()->all());
        self::assertSame(1, $this->calls);
    }

    public function testApiErrorWithoutCacheShowsNoMethods(): void
    {
        $this->responses = [self::errorResponse()];

        self::assertTrue($this->cache()->get()->isEmpty());
        self::assertCount(1, $this->logger->entries);
    }

    private function cache(int $now = self::NOW): AvailableMethodsCache
    {
        $http = new MockHttpClient(function (): MockResponse {
            ++$this->calls;

            return array_shift($this->responses) ?? throw new \LogicException('Unexpected API call.');
        });
        $client = new PensopayClient(new ClientConfig('sk_test_key', Environment::Test), $http);

        return new AvailableMethodsCache($client, $this->store, $this->logger, 'this-account', static fn (): int => $now);
    }

    /**
     * @param list<string> $methods
     */
    private static function entry(array $methods, int $expiresAt, string $account = 'this-account'): string
    {
        return (string) json_encode(['account' => $account, 'expires_at' => $expiresAt, 'methods' => $methods]);
    }

    private static function methodsResponse(): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__ . '/../../Fixtures/Api/methods.json'));
    }

    private static function errorResponse(): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__ . '/../../Fixtures/Api/error_500.json'), ['http_code' => 500]);
    }
}
