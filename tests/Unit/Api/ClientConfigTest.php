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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientConfigTest extends TestCase
{
    private const API_KEY = 'sk_test_0123456789abcdefSECRETwxyz';

    public function testDefaults(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test);

        self::assertSame(self::API_KEY, $config->getApiKey());
        self::assertSame(Environment::Test, $config->getEnvironment());
        self::assertSame('https://api.pensopay.com/v2', $config->getBaseUrl());
        self::assertSame(ClientConfig::DEFAULT_BASE_URL, $config->getBaseUrl());
        self::assertSame(10.0, $config->getTimeout());
    }

    public function testKeepsGivenEnvironment(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Live);

        self::assertSame(Environment::Live, $config->getEnvironment());
    }

    public function testTrimsApiKey(): void
    {
        $config = new ClientConfig("  \t" . self::API_KEY . "\n", Environment::Test);

        self::assertSame(self::API_KEY, $config->getApiKey());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield 'whitespace' => ["\t\n "];
    }

    #[DataProvider('emptyKeys')]
    public function testRejectsEmptyApiKey(string $key): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ClientConfig($key, Environment::Test);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validBaseUrls(): iterable
    {
        yield 'no trailing slash' => ['https://api.pensopay.com/v2', 'https://api.pensopay.com/v2'];
        yield 'trailing slash' => ['https://api.pensopay.com/v2/', 'https://api.pensopay.com/v2'];
        yield 'several trailing slashes' => ['https://api.pensopay.com/v2///', 'https://api.pensopay.com/v2'];
        yield 'staging with port' => ['https://staging.example.test:8443/v2/', 'https://staging.example.test:8443/v2'];
        yield 'upper case scheme' => ['HTTPS://api.pensopay.com/v2', 'HTTPS://api.pensopay.com/v2'];
        yield 'surrounding whitespace' => [' https://api.pensopay.com/v2 ', 'https://api.pensopay.com/v2'];
    }

    #[DataProvider('validBaseUrls')]
    public function testNormalizesBaseUrl(string $given, string $expected): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test, $given);

        self::assertSame($expected, $config->getBaseUrl());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBaseUrls(): iterable
    {
        yield 'http' => ['http://api.pensopay.com/v2'];
        yield 'no scheme' => ['api.pensopay.com/v2'];
        yield 'other scheme' => ['ftp://api.pensopay.com/v2'];
        yield 'empty' => [''];
        yield 'not a url' => ['not a url'];
        yield 'scheme only' => ['https://'];
        yield 'credentials' => ['https://user:pass@api.pensopay.com/v2'];
        yield 'query' => ['https://api.pensopay.com/v2?debug=1'];
        yield 'fragment' => ['https://api.pensopay.com/v2#x'];
    }

    #[DataProvider('invalidBaseUrls')]
    public function testRejectsInvalidBaseUrl(string $baseUrl): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ClientConfig(self::API_KEY, Environment::Test, $baseUrl);
    }

    public function testRejectsNonPositiveTimeout(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ClientConfig(self::API_KEY, Environment::Test, ClientConfig::DEFAULT_BASE_URL, 0.0);
    }

    public function testMasksKeyShowingOnlyLastCharacters(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test);

        self::assertSame('****wxyz', $config->getMaskedApiKey());
    }

    public function testFullyMasksShortKey(): void
    {
        $config = new ClientConfig('short-key', Environment::Test);

        self::assertSame('****', $config->getMaskedApiKey());
    }

    public function testVarDumpDoesNotShowKey(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test);

        ob_start();
        var_dump($config);
        $output = (string) ob_get_clean();

        self::assertStringNotContainsString(self::API_KEY, $output);
        self::assertStringNotContainsString('SECRET', $output);
        self::assertStringContainsString('****wxyz', $output);
    }

    public function testPrintRDoesNotShowKey(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test);

        $output = print_r($config, true);

        self::assertStringNotContainsString(self::API_KEY, $output);
        self::assertStringNotContainsString('SECRET', $output);
    }

    public function testJsonEncodeDoesNotShowKey(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test);

        self::assertStringNotContainsString(self::API_KEY, (string) json_encode($config));
    }

    public function testCannotBeSerialized(): void
    {
        $config = new ClientConfig(self::API_KEY, Environment::Test);

        $this->expectException(\LogicException::class);

        serialize($config);
    }

    public function testCannotBeUnserialized(): void
    {
        $this->expectException(\LogicException::class);

        // Crafted payload, as it would look if an older or patched class had been serialized.
        unserialize('O:' . strlen(ClientConfig::class) . ':"' . ClientConfig::class . '":0:{}');
    }

    public function testErrorMessagesDoNotContainKey(): void
    {
        try {
            new ClientConfig(self::API_KEY, Environment::Test, 'http://api.pensopay.com/v2');
            self::fail('Expected an exception for an http base URL.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringNotContainsString(self::API_KEY, $e->getMessage());
        }
    }

    public function testHasNoOptionToDisableTlsVerification(): void
    {
        $reflection = new \ReflectionClass(ClientConfig::class);
        $names = array_map(
            static fn (\ReflectionParameter $p): string => strtolower($p->getName()),
            $reflection->getConstructor()?->getParameters() ?? []
        );

        self::assertSame(['apikey', 'environment', 'baseurl', 'timeout'], $names);
        foreach ($reflection->getMethods() as $method) {
            self::assertDoesNotMatchRegularExpression('/verify|ssl|tls|insecure/i', $method->getName());
        }
    }
}
