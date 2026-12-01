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

namespace PensoPay\PrestaShop\Api;

use PensoPay\PrestaShop\Api\Dto\Account;
use PensoPay\PrestaShop\Api\Dto\PaymentMethods;
use PensoPay\PrestaShop\Api\Exception\ErrorMapper;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Uses only HttpClientInterface API from contracts 1.1, which PrestaShop 8.x ships.
 */
final class PensopayClient
{
    private const MAX_DURATION = 30.0;

    public function __construct(
        private readonly ClientConfig $config,
        private readonly HttpClientInterface $http,
        private readonly string $moduleVersion = 'dev',
    ) {
    }

    public function getEnvironment(): Environment
    {
        return $this->config->getEnvironment();
    }

    /**
     * @throws PensopayException
     */
    public function getAccount(): Account
    {
        return Account::fromArray($this->request('GET', '/account'));
    }

    /**
     * @throws PensopayException
     */
    public function getMethods(): PaymentMethods
    {
        return PaymentMethods::fromArray($this->request('GET', '/methods'));
    }

    /**
     * @return array<mixed>
     *
     * @throws PensopayException
     */
    private function request(string $method, string $path): array
    {
        try {
            $response = $this->http->request($method, $this->config->getBaseUrl() . $path, [
                'auth_bearer' => $this->config->getApiKey(),
                'headers' => [
                    'Accept' => 'application/json',
                    ApiVersion::HEADER_NAME => ApiVersion::HEADER_VERSION,
                    'User-Agent' => 'pensopay-prestashop/' . $this->moduleVersion,
                ],
                'timeout' => $this->config->getTimeout(),
                'max_duration' => self::MAX_DURATION,
                'verify_peer' => true,
                'verify_host' => true,
            ]);

            // Responses are lazy: transport errors surface here, not in request().
            $status = $response->getStatusCode();

            if ($status < 200 || $status >= 300) {
                throw ErrorMapper::fromResponse($status, $response->getContent(false), $this->config);
            }

            return $response->toArray(false);
        } catch (DecodingExceptionInterface) {
            throw UnexpectedResponseException::invalidBody('The body is not a JSON object.', $status ?? null);
        } catch (TransportExceptionInterface $e) {
            throw ErrorMapper::fromTransport($e, $this->config);
        }
    }
}
