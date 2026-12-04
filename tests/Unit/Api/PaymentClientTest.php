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
use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Api\Dto\Request\CreatePaymentRequest;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\Exception\PaymentRejectedException;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\Exception\RateLimitException;
use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;
use PensoPay\PrestaShop\Api\Exception\ValidationException;
use PensoPay\PrestaShop\Api\PensopayClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PaymentClientTest extends TestCase
{
    private const API_KEY = 'sk_test_0123456789abcdefSECRETwxyz';
    private const BASE = 'https://api.pensopay.com/v2';
    private const ID = 1100000123;

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../Fixtures/Api/' . $name);
    }

    private static function client(MockHttpClient $http): PensopayClient
    {
        return new PensopayClient(new ClientConfig(self::API_KEY, Environment::Test), $http);
    }

    /**
     * @return iterable<string, array{\Closure(PensopayClient): Payment, string, string, string, string}>
     */
    public static function endpoints(): iterable
    {
        yield 'create' => [
            fn (PensopayClient $c) => $c->createPayment(new CreatePaymentRequest(10050, 'DKK', 'ps-42')),
            'POST', '/payments', '{"amount":10050,"currency":"DKK","order_id":"ps-42","testmode":true}', 'payment_created.json',
        ];
        yield 'get' => [fn (PensopayClient $c) => $c->getPayment(self::ID), 'GET', '/payments/' . self::ID, '', 'payment_authorized.json'];
        yield 'update' => [
            fn (PensopayClient $c) => $c->updatePayment(self::ID, ['ps_order_id' => '42', 'ps_order_reference' => 'XKBKNABJK']),
            'PATCH', '/payments/' . self::ID, '{"variables":{"ps_order_id":"42","ps_order_reference":"XKBKNABJK"}}', 'payment_authorized.json',
        ];
        yield 'full capture' => [fn (PensopayClient $c) => $c->capturePayment(self::ID), 'POST', '/payments/' . self::ID . '/capture', '', 'payment_partially_captured.json'];
        yield 'partial capture' => [fn (PensopayClient $c) => $c->capturePayment(self::ID, 2500), 'POST', '/payments/' . self::ID . '/capture', '{"amount":2500}', 'payment_partially_captured.json'];
        yield 'full refund' => [fn (PensopayClient $c) => $c->refundPayment(self::ID), 'POST', '/payments/' . self::ID . '/refund', '', 'payment_refunded.json'];
        yield 'partial refund' => [fn (PensopayClient $c) => $c->refundPayment(self::ID, 2500), 'POST', '/payments/' . self::ID . '/refund', '{"amount":2500}', 'payment_refunded.json'];
        yield 'cancel' => [fn (PensopayClient $c) => $c->cancelPayment(self::ID), 'POST', '/payments/' . self::ID . '/cancel', '', 'payment_canceled.json'];
    }

    /**
     * @param \Closure(PensopayClient): Payment $call
     */
    #[DataProvider('endpoints')]
    public function testBuildsRequestAndMapsPayment(\Closure $call, string $method, string $path, string $body, string $fixture): void
    {
        $request = [];
        $http = new MockHttpClient(function (string $m, string $url, array $options) use (&$request, $fixture): MockResponse {
            $request = [$m, $url, $options['body'] ?? ''];

            return new MockResponse(self::fixture($fixture));
        });

        $payment = $call(self::client($http));

        self::assertSame([$method, self::BASE . $path, $body], $request);
        self::assertSame(self::ID, $payment->id);
    }

    /**
     * @return iterable<string, array{MockResponse, class-string<PensopayException>, string}>
     */
    public static function failures(): iterable
    {
        yield 'invalid state' => [new MockResponse(self::fixture('error_422_state.json'), ['http_code' => 422]), PaymentRejectedException::class, 'Invalid payment state for capture'];
        yield 'rate limited' => [new MockResponse(self::fixture('error_429.json'), ['http_code' => 429, 'response_headers' => ['Retry-After: 30']]), RateLimitException::class, 'HTTP 429'];
        yield 'missing field' => [new MockResponse('{"id":1}'), UnexpectedResponseException::class, '"amount"'];
    }

    /**
     * @param class-string<PensopayException> $expected
     */
    #[DataProvider('failures')]
    public function testMapsFailures(MockResponse $response, string $expected, string $message): void
    {
        try {
            self::client(new MockHttpClient($response))->capturePayment(self::ID);
            self::fail('Expected ' . $expected);
        } catch (PensopayException $e) {
            self::assertInstanceOf($expected, $e);
            self::assertStringContainsString($message, $e->getMessage());
            if ($e instanceof RateLimitException) {
                self::assertSame(30, $e->getRetryAfter());
            }
        }
    }

    public function testFailedCreateLeaksNeitherKeyNorCustomerData(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');
        $http = new MockHttpClient(new MockResponse(self::fixture('error_422_validation.json'), ['http_code' => 422]));
        $request = new CreatePaymentRequest(10050, 'DKK', 'ps-42', billingAddress: new Address(email: 'jane@example.test'));

        try {
            self::client($http)->createPayment($request);
            self::fail('Expected ValidationException.');
        } catch (ValidationException $e) {
            self::assertStringNotContainsString(substr(self::API_KEY, 0, 15), (string) $e);
            self::assertStringNotContainsString('jane@example.test', (string) $e);
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }

    /**
     * @return iterable<string, array{\Closure(PensopayClient): Payment}>
     */
    public static function invalidInput(): iterable
    {
        yield 'id 0' => [fn (PensopayClient $c) => $c->getPayment(0)];
        yield 'amount 0' => [fn (PensopayClient $c) => $c->refundPayment(self::ID, 0)];
    }

    /**
     * @param \Closure(PensopayClient): Payment $call
     */
    #[DataProvider('invalidInput')]
    public function testRejectsInvalidInputBeforeSending(\Closure $call): void
    {
        $this->expectException(\InvalidArgumentException::class);

        // Any request fails the test.
        $call(self::client(new MockHttpClient(fn () => self::fail('No request may be sent.'))));
    }
}
