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

namespace PensoPay\PrestaShop\Tests\Shop;

use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\PrestaShop\ClientFactory;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A pensopay API that answers getPayment and cancelPayment with a payment in a given state, and records every request.
 * A state of null or "error" answers 422, which the client turns into an exception.
 */
final class MockPensopay
{
    /** @var list<string> e.g. "GET /v2/payments/123" */
    public array $requests = [];

    private int $gets = 0;

    /**
     * @param \Closure(string): array<string, mixed> $payment builds the payment resource for a state
     * @param string|null $get the state of the first getPayment
     * @param string|null $cancel the state cancelPayment returns
     * @param string|null $refetch the state of every later getPayment; null repeats $get
     */
    public function __construct(
        private readonly \Closure $payment,
        private readonly ?string $get = null,
        private readonly ?string $cancel = null,
        private readonly ?string $refetch = null,
    ) {
    }

    public function client(): PensopayClient
    {
        $http = new MockHttpClient(fn (string $method, string $url): MockResponse => $this->respond($method, $url));

        return new PensopayClient(new ClientConfig('order-flow-test-key', Environment::Test), $http, 'order-flow', ClientFactory::createLogger());
    }

    private function respond(string $method, string $url): MockResponse
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $this->requests[] = $method . ' ' . $path;

        if ($method === 'POST' && str_ends_with($path, '/cancel')) {
            return $this->answer($this->cancel);
        }
        if ($method === 'GET') {
            return $this->answer($this->gets++ === 0 ? $this->get : ($this->refetch ?? $this->get));
        }

        return $this->answer(null);
    }

    private function answer(?string $state): MockResponse
    {
        $headers = ['response_headers' => ['content-type: application/json']];
        if ($state === null || $state === 'error') {
            return new MockResponse('{"message":"Mocked failure"}', ['http_code' => 422] + $headers);
        }

        return new MockResponse((string) json_encode(($this->payment)($state)), ['http_code' => 200] + $headers);
    }
}
