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

use PensoPay\PrestaShop\Api\Dto\PaymentMethods;
use PensoPay\PrestaShop\Service\Checkout\CheckoutContext;
use PensoPay\PrestaShop\Service\Payment\PaymentCheck;
use PensoPay\PrestaShop\Service\Payment\PaymentGuard;
use PensoPay\PrestaShop\Service\Payment\PaymentRejection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentGuardTest extends TestCase
{
    public function testValidCartPasses(): void
    {
        self::assertNull(self::check());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, PaymentRejection}>
     */
    public static function rejections(): iterable
    {
        yield 'cart not loaded' => [['cartLoaded' => false], [], PaymentRejection::InvalidCart];
        yield 'empty cart' => [['hasProducts' => false], [], PaymentRejection::InvalidCart];
        yield 'no customer' => [['hasCustomer' => false], [], PaymentRejection::InvalidCart];
        yield 'missing address' => [['hasAddresses' => false], [], PaymentRejection::InvalidCart];
        yield 'other customer\'s cart' => [['ownedByCustomer' => false], [], PaymentRejection::NotOwner];
        yield 'order already placed' => [['orderExists' => true], [], PaymentRejection::OrderExists];
        yield 'module not authorized' => [['moduleAuthorized' => false], [], PaymentRejection::NotAvailable];
        yield 'currency disallowed' => [[], ['currencyAllowed' => false], PaymentRejection::NotAvailable];
        yield 'country disallowed' => [[], ['countryAllowed' => false], PaymentRejection::NotAvailable];
        yield 'carrier disallowed' => [[], ['carrierAllowed' => false], PaymentRejection::NotAvailable];
        yield 'method not enabled' => [[], ['enabledMethods' => ['card']], PaymentRejection::MethodNotAllowed];
        yield 'unknown method' => [['method' => 'bogus'], [], PaymentRejection::MethodNotAllowed];
    }

    /**
     * @param array<string, mixed> $check
     * @param array<string, mixed> $context
     */
    #[DataProvider('rejections')]
    public function testRejects(array $check, array $context, PaymentRejection $expected): void
    {
        self::assertSame($expected, self::check($check, $context));
    }

    // A forged request for another customer's cart must not reach the API.
    public function testCartChecksRunBeforeReadingContextOrApi(): void
    {
        $fail = static fn () => self::fail('must not be called');

        $rejection = (new PaymentGuard())->check(self::paymentCheck(['ownedByCustomer' => false]), $fail, $fail);

        self::assertSame(PaymentRejection::NotOwner, $rejection);
    }

    /**
     * @param array<string, mixed> $check
     * @param array<string, mixed> $context
     */
    private static function check(array $check = [], array $context = []): ?PaymentRejection
    {
        return (new PaymentGuard())->check(
            self::paymentCheck($check),
            static fn (): CheckoutContext => new CheckoutContext(...$context + [
                'moduleActive' => true,
                'hasApiKey' => true,
                'currencyAllowed' => true,
                'countryAllowed' => true,
                'carrierAllowed' => true,
                'cartTotal' => 100.0,
                'minAmount' => null,
                'maxAmount' => null,
                'enabledMethods' => ['card', 'mobilepay'],
            ]),
            static fn (): PaymentMethods => PaymentMethods::fromArray(['methods' => ['card', 'mobilepay']])
        );
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function paymentCheck(array $overrides): PaymentCheck
    {
        return new PaymentCheck(...$overrides + [
            'cartLoaded' => true,
            'hasProducts' => true,
            'hasCustomer' => true,
            'hasAddresses' => true,
            'ownedByCustomer' => true,
            'orderExists' => false,
            'moduleAuthorized' => true,
            'method' => 'mobilepay',
        ]);
    }
}
