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

namespace PensoPay\PrestaShop\Tests\Unit\PrestaShop;

use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\Exception\MissingApiKeyException;
use PensoPay\PrestaShop\PrestaShop\ClientFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ClientFactoryTest extends TestCase
{
    private const API_KEY = 'sk_test_0123456789abcdefSECRETwxyz';

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function missingKeys(): iterable
    {
        yield 'not set' => [null];
        yield 'blank' => ['  '];
    }

    #[DataProvider('missingKeys')]
    public function testThrowsWhenApiKeyIsMissing(?string $key): void
    {
        $this->expectException(MissingApiKeyException::class);

        ClientFactory::fromValues($key, 'live', null, '1.0.0');
    }

    public function testDefaultsToProductionAndTest(): void
    {
        $url = null;
        $http = new MockHttpClient(function (string $method, string $requestUrl) use (&$url): MockResponse {
            $url = $requestUrl;

            return new MockResponse('{"methods":[]}');
        });

        $client = ClientFactory::fromValues(self::API_KEY, null, '', '1.0.0', $http);
        $client->getMethods();

        self::assertSame(Environment::Test, $client->getEnvironment());
        self::assertSame('https://api.pensopay.com/v2/methods', $url);
    }

    public function testUsesStoredEnvironmentAndBaseUrl(): void
    {
        $url = null;
        $http = new MockHttpClient(function (string $method, string $requestUrl) use (&$url): MockResponse {
            $url = $requestUrl;

            return new MockResponse('{"methods":[]}');
        });

        $client = ClientFactory::fromValues(self::API_KEY, 'live', 'https://staging.example.test/v2', '1.0.0', $http);
        $client->getMethods();

        self::assertSame(Environment::Live, $client->getEnvironment());
        self::assertSame('https://staging.example.test/v2/methods', $url);
    }

    public function testConfigKeysMatchModuleFile(): void
    {
        $module = (string) file_get_contents(dirname(__DIR__, 3) . '/pensopay.php');

        foreach ([ClientFactory::CONFIG_API_KEY, ClientFactory::CONFIG_ENVIRONMENT, ClientFactory::CONFIG_API_BASE_URL] as $key) {
            self::assertStringContainsString("'" . $key . "'", $module);
        }
    }
}
