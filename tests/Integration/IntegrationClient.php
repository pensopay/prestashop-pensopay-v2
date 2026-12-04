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

namespace PensoPay\PrestaShop\Tests\Integration;

use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\PensopayClient;
use Symfony\Component\HttpClient\HttpClient;

/**
 * Real API client. Skips the test unless PENSOPAY_TEST_API_KEY is set (PENSOPAY_TEST_BASE_URL is optional).
 */
trait IntegrationClient
{
    private static function client(?string $apiKey = null): PensopayClient
    {
        $key = getenv('PENSOPAY_TEST_API_KEY');
        if (!is_string($key) || $key === '') {
            self::markTestSkipped('PENSOPAY_TEST_API_KEY is not set.');
        }

        $baseUrl = getenv('PENSOPAY_TEST_BASE_URL');

        $config = new ClientConfig($apiKey ?? $key, Environment::Test, is_string($baseUrl) ? $baseUrl : null);

        return new PensopayClient($config, HttpClient::create(), 'integration-test');
    }
}
