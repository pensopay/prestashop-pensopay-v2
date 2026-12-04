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

namespace PensoPay\PrestaShop\Tests\Unit\Api\Exception;

use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\Exception\AuthenticationException;
use PensoPay\PrestaShop\Api\Exception\ErrorMapper;
use PensoPay\PrestaShop\Api\Exception\NetworkException;
use PensoPay\PrestaShop\Api\Exception\NotFoundException;
use PensoPay\PrestaShop\Api\Exception\PaymentRejectedException;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\Exception\PermissionException;
use PensoPay\PrestaShop\Api\Exception\RateLimitException;
use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;
use PensoPay\PrestaShop\Api\Exception\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;

final class ErrorMapperTest extends TestCase
{
    private const API_KEY = 'sk_test_0123456789abcdefSECRETwxyz';

    private ClientConfig $config;

    protected function setUp(): void
    {
        $this->config = new ClientConfig(self::API_KEY, Environment::Test);
    }

    /**
     * @return iterable<string, array{int, class-string<PensopayException>}>
     */
    public static function statusMapping(): iterable
    {
        yield '401' => [401, AuthenticationException::class];
        yield '403' => [403, PermissionException::class];
        yield '400' => [400, UnexpectedResponseException::class];
        yield '404' => [404, NotFoundException::class];
        yield '422' => [422, PaymentRejectedException::class];
        yield '429' => [429, RateLimitException::class];
        yield '500' => [500, UnexpectedResponseException::class];
    }

    /**
     * @param class-string<PensopayException> $expected
     */
    #[DataProvider('statusMapping')]
    public function testMapsStatusToExceptionType(int $status, string $expected): void
    {
        $e = ErrorMapper::fromResponse($status, '{"message":"From the API"}', $this->config);

        self::assertInstanceOf($expected, $e);
        self::assertSame($status, $e->getStatusCode());
        self::assertSame('From the API', $e->getApiMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodiesWithoutMessage(): iterable
    {
        yield 'empty' => [''];
        yield 'html error page' => ['<html><h1>502 Bad Gateway</h1></html>'];
        yield 'malformed json' => ['{"message": "cut off'];
        yield 'message not a string' => ['{"message":{"nested":true}}'];
    }

    #[DataProvider('bodiesWithoutMessage')]
    public function testApiMessageIsNullWhenBodyHasNone(string $body): void
    {
        self::assertNull(ErrorMapper::fromResponse(502, $body, $this->config)->getApiMessage());
    }

    public function testCleansApiMessage(): void
    {
        $body = (string) json_encode(['message' => 'Token ' . self::API_KEY . " revoked\r\n" . str_repeat('a', 600)]);

        $message = (string) ErrorMapper::fromResponse(401, $body, $this->config)->getApiMessage();

        self::assertStringStartsWith('Token **** revoked a', $message);
        self::assertSame(503, strlen($message));
    }

    public function testRejectionShowsApiReason(): void
    {
        $e = ErrorMapper::fromResponse(422, '{"message":"Invalid payment state for capture"}', $this->config);

        self::assertNotInstanceOf(ValidationException::class, $e);
        self::assertSame('pensopay rejected the request: Invalid payment state for capture', $e->getMessage());
    }

    public function testValidationErrorsAreCleanedAndCapped(): void
    {
        $errors = ['amount' => ['property "amount" is missing'], 'order_id' => ['key ' . self::API_KEY . "\nused", 42]];
        for ($i = 0; $i < 30; ++$i) {
            $errors['field' . $i] = ['bad'];
        }
        $body = (string) json_encode(['message' => 'Validation failed', 'errors' => $errors]);

        $e = ErrorMapper::fromResponse(422, $body, $this->config);

        self::assertInstanceOf(ValidationException::class, $e);
        self::assertStringStartsWith('pensopay rejected the request: Validation failed (fields: amount, order_id, field0', $e->getMessage());
        self::assertSame(['property "amount" is missing'], $e->getFieldErrors()['amount']);
        self::assertSame(['key **** used'], $e->getFieldErrors()['order_id']);
        self::assertCount(20, $e->getFieldErrors());
    }

    /**
     * @return iterable<string, array{array<string, list<string>>, int|null}>
     */
    public static function retryAfterHeaders(): iterable
    {
        yield 'seconds' => [['retry-after' => ['30']], 30];
        yield 'http date' => [['retry-after' => ['Wed, 21 Oct 2026 07:28:00 GMT']], null];
        yield 'missing' => [[], null];
    }

    /**
     * @param array<string, list<string>> $headers
     */
    #[DataProvider('retryAfterHeaders')]
    public function testReadsRetryAfterSeconds(array $headers, ?int $expected): void
    {
        $e = ErrorMapper::fromResponse(429, '', $this->config, $headers);

        self::assertInstanceOf(RateLimitException::class, $e);
        self::assertSame($expected, $e->getRetryAfter());
    }

    public function testMapsTransportFailureWithoutChainingIt(): void
    {
        $transport = new TransportException(
            'Could not resolve host for "https://api.pensopay.com/v2?k=' . self::API_KEY . '".',
            0,
            new \RuntimeException('inner')
        );

        $e = ErrorMapper::fromTransport($transport, $this->config);

        self::assertInstanceOf(NetworkException::class, $e);
        self::assertNull($e->getStatusCode());
        self::assertNull($e->getPrevious());
        self::assertStringContainsString('TransportException: Could not resolve host', $e->getMessage());
        self::assertStringNotContainsString('SECRET', $e->getMessage());
    }

    // PHP 8.1 ignores #[\SensitiveParameter], so string arguments land in traces.
    public function testKeyNeverAppearsInStackTrace(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            $exceptions = [
                ErrorMapper::fromResponse(401, '', $this->config),
                ErrorMapper::fromTransport(new TransportException('timeout'), $this->config),
            ];
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }

        foreach ($exceptions as $e) {
            // getTraceAsString() cuts strings to 15 characters.
            self::assertStringNotContainsString(substr(self::API_KEY, 0, 15), $e->getTraceAsString());
            self::assertStringNotContainsString('SECRET', print_r($e->getTrace(), true));
        }
    }
}
