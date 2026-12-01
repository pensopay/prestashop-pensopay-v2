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
use PensoPay\PrestaShop\Api\Exception\ConfigurationException;
use PensoPay\PrestaShop\Api\PensopayClient;
use Symfony\Component\HttpClient\HttpClient;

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
     * @throws ConfigurationException
     */
    public static function create(string $moduleVersion): PensopayClient
    {
        $config = new ClientConfig(
            (string) self::get(self::CONFIG_API_KEY),
            Environment::fromConfig(self::get(self::CONFIG_ENVIRONMENT)),
            self::get(self::CONFIG_API_BASE_URL)
        );

        return new PensopayClient($config, HttpClient::create(), $moduleVersion);
    }

    private static function get(string $key): ?string
    {
        $value = \Configuration::get($key);

        return is_string($value) ? $value : null;
    }
}
