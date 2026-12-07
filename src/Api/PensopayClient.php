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
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Api\Log\LogMasker;
use PensoPay\PrestaShop\Api\Log\NullLogger;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Uses only HttpClientInterface API from contracts 1.1, which PrestaShop 8.x ships.
 */
final class PensopayClient
{
    private const MAX_DURATION = 30.0;

    private readonly LogMasker $masker;

    public function __construct(
        private readonly ClientConfig $config,
        private readonly HttpClientInterface $http,
        private readonly string $moduleVersion = 'dev',
        private readonly ApiLogger $logger = new NullLogger(),
    ) {
        $this->masker = new LogMasker($config);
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
        return $this->request('GET', '/account', Account::fromArray(...));
    }

    /**
     * @throws PensopayException
     */
    public function getMethods(): PaymentMethods
    {
        return $this->request('GET', '/methods', PaymentMethods::fromArray(...));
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

        return $this->request('POST', '/payments', Payment::fromArray(...), $body);
    }

    /**
     * @throws PensopayException
     */
    public function getPayment(int $id): Payment
    {
        return $this->request('GET', self::paymentPath($id), Payment::fromArray(...));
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
        return $this->request('PATCH', self::paymentPath($id), Payment::fromArray(...), ['variables' => (object) $variables]);
    }

    /**
     * @param int|null $amount minor units; null captures the full authorized amount including card fee
     *
     * @throws PensopayException
     */
    public function capturePayment(int $id, ?int $amount = null): Payment
    {
        return $this->request('POST', self::paymentPath($id, '/capture'), Payment::fromArray(...), self::amountBody($amount));
    }

    /**
     * @param int|null $amount minor units; null refunds the full captured amount
     *
     * @throws PensopayException
     */
    public function refundPayment(int $id, ?int $amount = null): Payment
    {
        return $this->request('POST', self::paymentPath($id, '/refund'), Payment::fromArray(...), self::amountBody($amount));
    }

    /**
     * @throws PensopayException
     */
    public function cancelPayment(int $id): Payment
    {
        return $this->request('POST', self::paymentPath($id, '/cancel'), Payment::fromArray(...));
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
     * Logs every failure, and every request when debug is on. Parsing runs here so its errors are logged too.
     *
     * @template T
     *
     * @param \Closure(array<mixed>): T $parse
     * @param array<string, mixed>|null $body sent as JSON; null sends no body
     *
     * @return T
     *
     * @throws PensopayException
     */
    private function request(string $method, string $path, \Closure $parse, ?array $body = null): mixed
    {
        $start = hrtime(true);
        $status = null;
        $response = null;

        try {
            $result = $parse($this->send($method, $path, $body, $status, $response));
        } catch (PensopayException $e) {
            $this->logger->error(
                'pensopay API request failed',
                $this->logContext($method, $path, $start, $status, $body, $response)
                    + ['exception' => (new \ReflectionClass($e))->getShortName(), 'error' => $e->getMessage()]
            );

            throw $e;
        }

        if ($this->logger->isDebug()) {
            $this->logger->debug('pensopay API request', $this->logContext($method, $path, $start, $status, $body, $response));
        }

        return $result;
    }

    /**
     * Never log $options: they hold the API key.
     *
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function logContext(string $method, string $path, int $start, ?int $status, ?array $body, ?ResponseInterface $response): array
    {
        $context = [
            'method' => $method,
            'path' => $path,
            'status' => $status,
            'duration_ms' => round((hrtime(true) - $start) / 1e6, 1),
        ];

        if ($this->logger->isDebug()) {
            $context['request_body'] = $body === null ? null : $this->masker->body((string) json_encode($body));
            try {
                $context['response_body'] = $response === null ? null : $this->masker->body($response->getContent(false));
            } catch (TransportExceptionInterface) {
                $context['response_body'] = null;
            }
        }

        return $context;
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @param-out int|null $status
     * @param-out ResponseInterface|null $response
     *
     * @return array<mixed>
     *
     * @throws PensopayException
     */
    private function send(string $method, string $path, ?array $body, ?int &$status, ?ResponseInterface &$response): array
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
            throw UnexpectedResponseException::invalidBody('The body is not a JSON object.', $status);
        } catch (TransportExceptionInterface $e) {
            throw ErrorMapper::fromTransport($e, $this->config);
        }
    }
}
