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

namespace PensoPay\PrestaShop\Tests\Unit\Api;

use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\Exception\AuthenticationException;
use PensoPay\PrestaShop\Api\Exception\NetworkException;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\Exception\PermissionException;
use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;
use PensoPay\PrestaShop\Api\PensopayClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PensopayClientTest extends TestCase
{
    private const API_KEY = 'sk_test_0123456789abcdefSECRETwxyz';

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../Fixtures/Api/' . $name);
    }

    private static function client(MockResponse|callable $response, string $baseUrl = ClientConfig::DEFAULT_BASE_URL): PensopayClient
    {
        $config = new ClientConfig(self::API_KEY, Environment::Live, $baseUrl);

        return new PensopayClient($config, new MockHttpClient($response), '1.2.3');
    }

    public function testGetAccountSendsAuthenticatedRequest(): void
    {
        $request = [];
        $client = self::client(function (string $method, string $url, array $options) use (&$request): MockResponse {
            $request = compact('method', 'url', 'options');

            return new MockResponse(self::fixture('account.json'));
        });

        $account = $client->getAccount();

        self::assertSame(1234567, $account->id);
        self::assertSame('GET', $request['method']);
        self::assertSame('https://api.pensopay.com/v2/account', $request['url']);

        $headers = implode("\n", $request['options']['headers']);
        self::assertStringContainsString('Authorization: Bearer ' . self::API_KEY, $headers);
        self::assertStringContainsString('pensopay-version: 2026-08.knut', $headers);
        self::assertStringContainsString('Accept: application/json', $headers);
        self::assertStringContainsString('User-Agent: pensopay-prestashop/1.2.3', $headers);
        self::assertTrue($request['options']['verify_peer']);
        self::assertTrue($request['options']['verify_host']);
        self::assertSame(10.0, $request['options']['timeout']);
    }

    public function testGetMethods(): void
    {
        $url = null;
        $client = self::client(function (string $method, string $requestUrl) use (&$url): MockResponse {
            $url = $requestUrl;

            return new MockResponse(self::fixture('methods.json'));
        });

        self::assertSame(['card', 'mobilepay', 'anyday'], $client->getMethods()->all());
        self::assertSame('https://api.pensopay.com/v2/methods', $url);
    }

    public function testUsesBaseUrlOverride(): void
    {
        $url = null;
        $client = self::client(function (string $method, string $requestUrl) use (&$url): MockResponse {
            $url = $requestUrl;

            return new MockResponse(self::fixture('methods.json'));
        }, 'https://staging.example.test/v2/');

        $client->getMethods();

        self::assertSame('https://staging.example.test/v2/methods', $url);
    }

    public function testExposesConfiguredEnvironment(): void
    {
        self::assertSame(Environment::Live, self::client(new MockResponse('{}'))->getEnvironment());
    }

    /**
     * @return iterable<string, array{MockResponse, class-string<PensopayException>}>
     */
    public static function failures(): iterable
    {
        yield 'invalid key' => [new MockResponse(self::fixture('error_401.json'), ['http_code' => 401]), AuthenticationException::class];
        yield 'forbidden' => [new MockResponse(self::fixture('error_403.json'), ['http_code' => 403]), PermissionException::class];
        yield 'server error' => [new MockResponse(self::fixture('error_500.json'), ['http_code' => 500]), UnexpectedResponseException::class];
        yield 'timeout' => [new MockResponse('', ['error' => 'Idle timeout reached']), NetworkException::class];
        yield 'malformed json' => [new MockResponse(self::fixture('malformed.txt')), UnexpectedResponseException::class];
        yield 'empty body' => [new MockResponse(''), UnexpectedResponseException::class];
        yield 'json scalar' => [new MockResponse('"ok"'), UnexpectedResponseException::class];
        yield 'missing id' => [new MockResponse('{"name":"Shop"}'), UnexpectedResponseException::class];
    }

    /**
     * @param class-string<PensopayException> $expected
     */
    #[DataProvider('failures')]
    public function testMapsFailuresWithoutLeakingKey(MockResponse $response, string $expected): void
    {
        // Record arguments in traces, as PHP 8.1 does when this is off.
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            self::client($response)->getAccount();
            self::fail('Expected ' . $expected);
        } catch (PensopayException $e) {
            self::assertInstanceOf($expected, $e);
            // (string) $e holds the message and the trace. Traces cut strings to 15 characters.
            self::assertStringNotContainsString(substr(self::API_KEY, 0, 15), (string) $e);
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }
}
