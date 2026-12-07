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

namespace PensoPay\PrestaShop\Tests\Unit\Api\Log;

use PensoPay\PrestaShop\Api\ClientConfig;
use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Api\Dto\Request\CreatePaymentRequest;
use PensoPay\PrestaShop\Api\Environment;
use PensoPay\PrestaShop\Api\Log\LogMasker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LogMaskerTest extends TestCase
{
    private const API_KEY = 'sk_test_0123456789abcdefSECRETwxyz';

    private LogMasker $masker;

    protected function setUp(): void
    {
        $this->masker = new LogMasker(new ClientConfig(self::API_KEY, Environment::Test));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodiesWithCustomerData(): iterable
    {
        yield 'payment response' => [(string) file_get_contents(__DIR__ . '/../../../Fixtures/Api/payment_authorized.json')];

        $address = new Address('Jane Doe', 'Testvej 1', 'Aarhus', '8000', 'DK', 'jane@example.test', '+4512345678', '+4587654321');
        $request = new CreatePaymentRequest(10050, 'DKK', 'ps-42', billingAddress: $address, shippingAddress: $address, variables: ['note' => self::API_KEY]);

        yield 'create request' => [(string) json_encode($request->toArray())];
    }

    #[DataProvider('bodiesWithCustomerData')]
    public function testMasksCustomerDataAndApiKey(string $body): void
    {
        $masked = $this->masker->body($body);

        foreach (['Jane Doe', 'Testvej', 'Aarhus', '8000', 'jane@example.test', '+45', 'SECRET'] as $leak) {
            self::assertStringNotContainsString($leak, $masked);
        }
        self::assertStringContainsString('"country":"DK"', $masked);
        self::assertStringContainsString('"order_id":"ps-42"', $masked);
    }

    public function testNonJsonBodyIsReducedToLength(): void
    {
        self::assertSame('[non-JSON body, 47 bytes]', $this->masker->body('<html>' . self::API_KEY . '</html>'));
    }

    public function testMasksSecretHeaders(): void
    {
        $masked = $this->masker->headers([
            'Authorization' => 'Bearer ' . self::API_KEY,
            'pensopay-signature' => ['8cbd97ef823bf667'],
            'Content-Type' => 'application/json',
        ]);

        self::assertSame(['Authorization' => '****', 'pensopay-signature' => '****', 'Content-Type' => 'application/json'], $masked);
    }
}
