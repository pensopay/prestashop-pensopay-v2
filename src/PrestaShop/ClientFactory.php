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

namespace PensoPay\PrestaShop\PrestaShop;

use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\Exception\MissingApiKeyException;
use PensoPay\PrestaShop\Api\PensopayClient;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ClientFactory
{
    // Duplicated in pensopay.php, which can't load src/ on old PHP. ClientFactoryTest keeps them in sync.
    public const CONFIG_API_KEY = 'PENSOPAY_API_KEY';
    public const CONFIG_ENVIRONMENT = 'PENSOPAY_ENVIRONMENT';
    public const CONFIG_API_BASE_URL = 'PENSOPAY_API_BASE_URL';

    /**
     * @throws MissingApiKeyException
     */
    public static function create(string $moduleVersion): PensopayClient
    {
        return self::fromValues(
            self::get(self::CONFIG_API_KEY),
            self::get(self::CONFIG_ENVIRONMENT),
            self::get(self::CONFIG_API_BASE_URL),
            $moduleVersion
        );
    }

    /**
     * Separate from create() so it can be tested without PrestaShop's Configuration.
     *
     * @throws MissingApiKeyException
     */
    public static function fromValues(
        #[\SensitiveParameter] ?string $apiKey,
        ?string $environment,
        ?string $baseUrl,
        string $moduleVersion,
        ?HttpClientInterface $http = null,
    ): PensopayClient {
        if ($apiKey === null || trim($apiKey) === '') {
            throw new MissingApiKeyException();
        }

        $baseUrl = $baseUrl !== null && trim($baseUrl) !== '' ? $baseUrl : ClientConfig::DEFAULT_BASE_URL;
        $config = new ClientConfig($apiKey, Environment::fromConfig($environment), $baseUrl);

        return new PensopayClient($config, $http ?? HttpClient::create(), $moduleVersion);
    }

    private static function get(string $key): ?string
    {
        $value = \Configuration::get($key);

        return is_string($value) ? $value : null;
    }
}
