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
use PensoPay\PrestaShop\Api\Exception\ConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientConfigTest extends TestCase
{
    private const API_KEY = 'sk_test_0123456789abcdefSECRETwxyz';

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function unsetBaseUrls(): iterable
    {
        yield 'not set' => [null];
        yield 'blank' => ['  '];
    }

    #[DataProvider('unsetBaseUrls')]
    public function testDefaultsToProductionBaseUrl(?string $baseUrl): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test, $baseUrl);

        self::assertSame('https://api.pensopay.com/v2', $config->getBaseUrl());
    }

    public function testTrimsApiKey(): void
    {
        $config = new ClientConfig(' ' . self::API_KEY . "\n", Environment::Test);

        self::assertSame(self::API_KEY, $config->getApiKey());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => ['   '];
        yield 'inner space' => ['sk_test SECRET'];
        yield 'non-ascii' => ["sk_test\u{00A0}SECRET"];
    }

    #[DataProvider('invalidKeys')]
    public function testRejectsInvalidApiKeyWithoutEchoingIt(string $key): void
    {
        try {
            new ClientConfig($key, Environment::Test);
            self::fail('Expected ConfigurationException.');
        } catch (ConfigurationException $e) {
            self::assertStringNotContainsString('SECRET', $e->getMessage());
        }
    }

    public function testStripsTrailingSlashFromBaseUrl(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test, 'https://staging.example.test:8443/v2/');

        self::assertSame('https://staging.example.test:8443/v2', $config->getBaseUrl());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBaseUrls(): iterable
    {
        yield 'http' => ['http://api.pensopay.com/v2'];
        yield 'not a url' => ['api.pensopay.com/v2'];
        yield 'credentials' => ['https://user:pass@api.pensopay.com/v2'];
        yield 'query' => ['https://api.pensopay.com/v2?debug=1'];
    }

    #[DataProvider('invalidBaseUrls')]
    public function testRejectsInvalidBaseUrl(string $baseUrl): void
    {
        $this->expectException(ConfigurationException::class);

        new ClientConfig(self::API_KEY, Environment::Test, $baseUrl);
    }

    public function testRejectsNonPositiveTimeout(): void
    {
        $this->expectException(ConfigurationException::class);

        new ClientConfig(self::API_KEY, Environment::Test, null, 0.0);
    }

    public function testRedactReplacesKey(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test);

        self::assertSame('a **** b', $config->redact('a ' . self::API_KEY . ' b'));
    }

    public function testDumpsNeverShowKey(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test);

        ob_start();
        var_dump($config);
        $dumps = [(string) ob_get_clean(), print_r($config, true), (string) json_encode($config)];

        foreach ($dumps as $dump) {
            self::assertStringNotContainsString('SECRET', $dump);
        }
    }

    public function testCannotBeSerialized(): void
    {
        $this->expectException(\LogicException::class);

        serialize(new ClientConfig(self::API_KEY, Environment::Test));
    }

    public function testInvalidKeyNeverAppearsInStackTrace(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            new ClientConfig('sk_test SECRET with a space', Environment::Test);
            self::fail('Expected ConfigurationException.');
        } catch (ConfigurationException $e) {
            self::assertStringNotContainsString('SECRET', $e->getTraceAsString());
            self::assertStringNotContainsString('SECRET', print_r($e->getTrace(), true));
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }
}
