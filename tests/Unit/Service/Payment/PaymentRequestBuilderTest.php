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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Payment;

use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Service\Payment\PaymentInput;
use PensoPay\PrestaShop\Service\Payment\PaymentRequestBuilder;
use PHPUnit\Framework\TestCase;

final class PaymentRequestBuilderTest extends TestCase
{
    public function testMapsCartDataToRequest(): void
    {
        $request = PaymentRequestBuilder::build(self::input());

        self::assertSame([
            'amount' => 12550,
            'currency' => 'DKK',
            'order_id' => 'ps42-1-ab12',
            'locale' => 'da_DK',
            'methods' => ['mobilepay'],
            'success_url' => 'https://shop.test/return?id_cart=42&key=abc',
            'cancel_url' => 'https://shop.test/cancel?id_cart=42&key=abc',
            'callback_url' => 'https://shop.test/callback',
            'order' => [
                'billing_address' => ['name' => 'Jane Doe', 'country' => 'DK', 'email' => 'jane@example.test'],
                'shipping_address' => ['name' => 'John Doe', 'country' => 'SE'],
            ],
        ], $request->toArray());
    }

    public function testUnknownLocaleFallsBackToWindowDefault(): void
    {
        self::assertNull(PaymentRequestBuilder::build(self::input(locale: 'es-419'))->locale);
    }

    public function testRejectsNonHttpsUrl(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PaymentRequestBuilder::build(self::input(successUrl: 'http://shop.test/return'));
    }

    private static function input(string $locale = 'da-DK', string $successUrl = 'https://shop.test/return?id_cart=42&key=abc'): PaymentInput
    {
        return new PaymentInput(
            total: 125.5,
            currency: 'dkk',
            cartId: 42,
            attempt: 1,
            random: 'ab12',
            locale: $locale,
            billingAddress: new Address(name: 'Jane Doe', country: 'DK', email: 'jane@example.test'),
            shippingAddress: new Address(name: 'John Doe', country: 'SE'),
            successUrl: $successUrl,
            cancelUrl: 'https://shop.test/cancel?id_cart=42&key=abc',
            callbackUrl: 'https://shop.test/callback',
            method: 'mobilepay',
        );
    }
}
