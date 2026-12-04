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
use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\Api\Dto\PaymentMethods;
use PensoPay\PrestaShop\Api\Dto\Request\CreatePaymentRequest;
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
     * The API has no idempotency keys, and a unique order_id makes a repeated create fail with 422.
     *
     * @throws PensopayException
     */
    public function createPayment(CreatePaymentRequest $request): Payment
    {
        // Set here, never by the caller, so a Test config can't create real payments.
        $body = $request->toArray() + ['testmode' => $this->config->getEnvironment()->isTest()];

        return Payment::fromArray($this->request('POST', '/payments', $body));
    }

    /**
     * @throws PensopayException
     */
    public function getPayment(int $id): Payment
    {
        return Payment::fromArray($this->request('GET', self::paymentPath($id)));
    }

    /**
     * The API only allows variables to be updated.
     *
     * @param array<string, string> $variables
     *
     * @throws PensopayException
     */
    public function updatePayment(int $id, array $variables): Payment
    {
        // Cast so an empty map is sent as {} rather than [].
        return Payment::fromArray($this->request('PATCH', self::paymentPath($id), ['variables' => (object) $variables]));
    }

    /**
     * @param int|null $amount minor units; null captures the full authorized amount including card fee
     *
     * @throws PensopayException
     */
    public function capturePayment(int $id, ?int $amount = null): Payment
    {
        return Payment::fromArray($this->request('POST', self::paymentPath($id, '/capture'), self::amountBody($amount)));
    }

    /**
     * @param int|null $amount minor units; null refunds the full captured amount
     *
     * @throws PensopayException
     */
    public function refundPayment(int $id, ?int $amount = null): Payment
    {
        return Payment::fromArray($this->request('POST', self::paymentPath($id, '/refund'), self::amountBody($amount)));
    }

    /**
     * @throws PensopayException
     */
    public function cancelPayment(int $id): Payment
    {
        return Payment::fromArray($this->request('POST', self::paymentPath($id, '/cancel')));
    }

    private static function paymentPath(int $id, string $action = ''): string
    {
        if ($id < 1) {
            throw new \InvalidArgumentException('The payment ID must be a positive integer.');
        }

        return sprintf('/payments/%d%s', $id, $action);
    }

    /**
     * @return array{amount: int}|null
     */
    private static function amountBody(?int $amount): ?array
    {
        if ($amount === null) {
            return null;
        }

        if ($amount < 1) {
            throw new \InvalidArgumentException('The amount must be at least 1 in minor units.');
        }

        return ['amount' => $amount];
    }

    /**
     * @param array<string, mixed>|null $body sent as JSON; null sends no body
     *
     * @return array<mixed>
     *
     * @throws PensopayException
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $options = [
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
        ];

        if ($body !== null) {
            $options['json'] = $body;
        }

        try {
            $response = $this->http->request($method, $this->config->getBaseUrl() . $path, $options);

            // Responses are lazy: transport errors surface here, not in request().
            $status = $response->getStatusCode();

            if ($status < 200 || $status >= 300) {
                throw ErrorMapper::fromResponse($status, $response->getContent(false), $this->config, $response->getHeaders(false));
            }

            return $response->toArray(false);
        } catch (DecodingExceptionInterface) {
            throw UnexpectedResponseException::invalidBody('The body is not a JSON object.', $status ?? null);
        } catch (TransportExceptionInterface $e) {
            throw ErrorMapper::fromTransport($e, $this->config);
        }
    }
}
