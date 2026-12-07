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
use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Api\Dto\Request\CreatePaymentRequest;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\Tests\Unit\Api\Log\MemoryLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ClientLoggingTest extends TestCase
{
    private const API_KEY = 'sk_test_0123456789abcdefSECRETwxyz';
    private const ID = 1100000123;

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../Fixtures/Api/' . $name);
    }

    private static function client(MockResponse $response, MemoryLogger $logger): PensopayClient
    {
        return new PensopayClient(new ClientConfig(self::API_KEY, Environment::Test), new MockHttpClient($response), 'dev', $logger);
    }

    /**
     * @return iterable<string, array{MockResponse, int|null, string}>
     */
    public static function failures(): iterable
    {
        yield 'api error' => [new MockResponse(self::fixture('error_422_state.json'), ['http_code' => 422]), 422, 'PaymentRejectedException'];
        yield 'timeout' => [new MockResponse('', ['error' => 'Idle timeout reached']), null, 'NetworkException'];
        // Fails in Payment::fromArray(), after the HTTP call.
        yield 'unparseable 200' => [new MockResponse('{"id":1}'), 200, 'UnexpectedResponseException'];
    }

    #[DataProvider('failures')]
    public function testErrorIsLoggedWithoutBodies(MockResponse $response, ?int $status, string $exception): void
    {
        $logger = new MemoryLogger();

        try {
            self::client($response, $logger)->capturePayment(self::ID);
            self::fail('Expected an exception');
        } catch (PensopayException) {
        }

        self::assertCount(1, $logger->entries);
        $entry = $logger->entries[0];
        self::assertSame('error', $entry['level']);
        self::assertSame(['method', 'path', 'status', 'duration_ms', 'exception', 'error'], array_keys($entry['context']));
        self::assertSame('/payments/' . self::ID . '/capture', $entry['context']['path']);
        self::assertSame($status, $entry['context']['status']);
        self::assertIsFloat($entry['context']['duration_ms']);
        self::assertSame($exception, $entry['context']['exception']);
    }

    public function testSuccessIsNotLoggedAtErrorLevel(): void
    {
        $logger = new MemoryLogger();

        self::client(new MockResponse(self::fixture('payment_authorized.json')), $logger)->getPayment(self::ID);

        self::assertSame([], $logger->entries);
    }

    public function testDebugLogsMaskedBodies(): void
    {
        $logger = new MemoryLogger(debug: true);
        $address = new Address('Jane Doe', 'Testvej 1', 'Aarhus', '8000', 'DK', 'jane@example.test', '+4512345678');
        $request = new CreatePaymentRequest(10050, 'DKK', 'ps-42', billingAddress: $address, variables: ['note' => self::API_KEY]);

        self::client(new MockResponse(self::fixture('payment_authorized.json')), $logger)->createPayment($request);

        self::assertCount(1, $logger->entries);
        $context = $logger->entries[0]['context'];
        self::assertSame('debug', $logger->entries[0]['level']);
        self::assertStringContainsString('"order_id":"ps-42"', $context['request_body']);
        self::assertStringContainsString('"state":"authorized"', $context['response_body']);

        $logged = (string) json_encode($logger->entries);
        foreach (['Jane Doe', 'Testvej', 'jane@example.test', '+45', 'SECRET'] as $leak) {
            self::assertStringNotContainsString($leak, $logged);
        }
    }
}
