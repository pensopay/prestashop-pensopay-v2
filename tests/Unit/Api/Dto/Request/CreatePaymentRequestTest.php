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

namespace PensoPay\PrestaShop\Tests\Unit\Api\Dto\Request;

use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Api\Dto\Request\CreatePaymentRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CreatePaymentRequestTest extends TestCase
{
    public function testMinimalRequestSendsOnlyRequiredFields(): void
    {
        $request = new CreatePaymentRequest(10050, 'DKK', 'ps-42');

        self::assertSame(['amount' => 10050, 'currency' => 'DKK', 'order_id' => 'ps-42'], $request->toArray());
    }

    public function testFullRequestMatchesApiShape(): void
    {
        $request = new CreatePaymentRequest(
            amount: 10050,
            currency: 'DKK',
            orderId: 'ps-42',
            locale: 'da_DK',
            autocapture: false,
            testmode: true,
            methods: ['card', 'mobilepay'],
            successUrl: 'https://shop.example.test/success',
            cancelUrl: 'https://shop.example.test/cancel',
            callbackUrl: 'https://shop.example.test/callback',
            billingAddress: new Address(name: 'Jane Doe', country: 'DK', email: 'jane@example.test', phoneNumber: ''),
            shippingAddress: new Address(),
            variables: ['ps_cart_id' => '7'],
        );

        self::assertJsonStringEqualsJsonString(
            (string) json_encode([
                'amount' => 10050,
                'currency' => 'DKK',
                'order_id' => 'ps-42',
                'locale' => 'da_DK',
                'autocapture' => false,
                'testmode' => true,
                'methods' => ['card', 'mobilepay'],
                'success_url' => 'https://shop.example.test/success',
                'cancel_url' => 'https://shop.example.test/cancel',
                'callback_url' => 'https://shop.example.test/callback',
                // Empty phone and the empty shipping address are left out.
                'order' => ['billing_address' => ['name' => 'Jane Doe', 'country' => 'DK', 'email' => 'jane@example.test']],
                'variables' => ['ps_cart_id' => '7'],
            ]),
            (string) json_encode($request->toArray())
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): iterable
    {
        yield 'zero amount' => [['amount' => 0], 'amount'];
        yield 'lowercase currency' => [['currency' => 'dkk'], 'currency'];
        yield 'order id with space' => [['orderId' => 'ps 42'], 'order_id'];
        yield 'order id too long' => [['orderId' => str_repeat('a', 37)], 'order_id'];
        yield 'http url' => [['callbackUrl' => 'http://shop.example.test/callback'], 'callback_url'];
        yield 'empty method' => [['methods' => ['card', '']], 'methods'];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidInput')]
    public function testRejectsInvalidInputByFieldName(array $override, string $field): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('"%s"', $field));

        new CreatePaymentRequest(...array_merge(['amount' => 100, 'currency' => 'DKK', 'orderId' => 'ps-42'], $override));
    }

    public function testDumpsMaskCustomerData(): void
    {
        $request = new CreatePaymentRequest(100, 'DKK', 'ps-42', billingAddress: new Address(name: 'Jane Doe', country: 'DK', email: 'jane@example.test'));

        ob_start();
        var_dump($request);
        $dumps = [(string) ob_get_clean(), print_r($request, true), (string) json_encode($request)];

        foreach ($dumps as $dump) {
            self::assertStringNotContainsString('Jane', $dump);
            self::assertStringNotContainsString('jane@example.test', $dump);
        }
    }
}
