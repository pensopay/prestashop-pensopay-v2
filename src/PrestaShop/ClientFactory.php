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

use PensoPay\PrestaShop\Api\Callback\SignatureVerifier;
use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\Exception\ConfigurationException;
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Api\Log\FileLogger;
use PensoPay\PrestaShop\Api\Log\LogLevel;
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\Service\AvailableMethodsCache;
use PensoPay\PrestaShop\Service\Callback\CallbackDispatcher;
use PensoPay\PrestaShop\Service\Callback\CallbackProcessor;
use PensoPay\PrestaShop\Service\Callback\Payment\AuthorizedHandler;
use PensoPay\PrestaShop\Service\Callback\Payment\CanceledHandler;
use PensoPay\PrestaShop\Service\Callback\Payment\CapturedHandler;
use PensoPay\PrestaShop\Service\Callback\Payment\RefundedHandler;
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
    public const CONFIG_PRIVATE_KEY = 'PENSOPAY_PRIVATE_KEY';
    public const CONFIG_LOG_LEVEL = 'PENSOPAY_LOG_LEVEL';
    public const CONFIG_ENABLED_METHODS = 'PENSOPAY_ENABLED_METHODS';
    public const CONFIG_CTA_TEXT = 'PENSOPAY_CTA_TEXT';
    public const CONFIG_MIN_AMOUNT = 'PENSOPAY_MIN_AMOUNT';
    public const CONFIG_MAX_AMOUNT = 'PENSOPAY_MAX_AMOUNT';
    public const CONFIG_METHODS_CACHE = AvailableMethodsCache::CONFIG_KEY;

    // The methods fetch runs while the checkout page renders, so a slow API must not hold the customer for long.
    private const CHECKOUT_TIMEOUT = 3.0;

    /**
     * @throws ConfigurationException
     */
    public static function create(string $moduleVersion, float $timeout = ClientConfig::DEFAULT_TIMEOUT): PensopayClient
    {
        $config = new ClientConfig(
            (string) self::get(self::CONFIG_API_KEY),
            Environment::fromConfig(self::get(self::CONFIG_ENVIRONMENT)),
            self::get(self::CONFIG_API_BASE_URL),
            $timeout
        );

        return new PensopayClient($config, HttpClient::create(), $moduleVersion, self::createLogger());
    }

    // var/ is denied by PrestaShop's own var/.htaccess.
    public static function createLogger(): ApiLogger
    {
        return new FileLogger(_PS_ROOT_DIR_ . '/var/logs', LogLevel::fromConfig(self::get(self::CONFIG_LOG_LEVEL)));
    }

    /**
     * @throws ConfigurationException
     */
    public static function createMethodsCache(string $moduleVersion): AvailableMethodsCache
    {
        // A changed key, environment or base URL is a different account, so the old entry is ignored.
        $account = hash('sha256', implode("\n", [
            (string) self::get(self::CONFIG_API_KEY),
            (string) self::get(self::CONFIG_ENVIRONMENT),
            (string) self::get(self::CONFIG_API_BASE_URL),
        ]));

        return new AvailableMethodsCache(self::create($moduleVersion, self::CHECKOUT_TIMEOUT), new ConfigurationStore(), self::createLogger(), $account);
    }

    public static function createSignatureVerifier(): SignatureVerifier
    {
        return new SignatureVerifier((string) self::get(self::CONFIG_PRIVATE_KEY));
    }

    // recurring and mandate are registered without handlers: subscriptions add theirs here.
    public static function createCallbackProcessor(\PaymentModule $module, \Context $context): CallbackProcessor
    {
        $logger = self::createLogger();
        $orders = new PaymentOrderCreator($module, $context, $logger);
        $sync = new PaymentOrderSync($logger);

        return new CallbackProcessor(
            self::createSignatureVerifier(),
            new CallbackDispatcher([
                'payment' => [
                    'authorized' => new AuthorizedHandler($orders, $logger),
                    'captured' => new CapturedHandler($orders, $sync, $logger),
                    'refunded' => new RefundedHandler($sync, $logger),
                    'canceled' => new CanceledHandler($sync, $logger),
                ],
                'recurring' => [],
                'mandate' => [],
            ]),
            new CallbackEventRepository(),
            $logger
        );
    }

    private static function get(string $key): ?string
    {
        $value = \Configuration::get($key);

        return is_string($value) ? $value : null;
    }
}
