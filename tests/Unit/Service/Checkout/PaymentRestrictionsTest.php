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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Checkout;

use PensoPay\PrestaShop\Api\Dto\PaymentMethods;
use PensoPay\PrestaShop\Service\Checkout\CheckoutContext;
use PensoPay\PrestaShop\Service\Checkout\PaymentRestrictions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentRestrictionsTest extends TestCase
{
    public function testShowsEnabledAndAvailableMethodsInCatalogOrder(): void
    {
        $context = self::context(['enabledMethods' => ['anyday', 'card', 'mobilepay']]);

        self::assertSame(
            ['card', 'mobilepay', 'anyday'],
            self::allowed($context, ['mobilepay', 'klarna', 'anyday', 'card'])
        );
    }

    public function testMethodMustBeBothEnabledAndAvailable(): void
    {
        $context = self::context(['enabledMethods' => ['card', 'mobilepay']]);

        self::assertSame(['card'], self::allowed($context, ['card', 'anyday']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function closedGates(): iterable
    {
        yield 'module inactive' => [['moduleActive' => false]];
        yield 'no API key' => [['hasApiKey' => false]];
        yield 'currency not allowed' => [['currencyAllowed' => false]];
        yield 'country not allowed' => [['countryAllowed' => false]];
        yield 'carrier not allowed' => [['carrierAllowed' => false]];
        yield 'below minimum' => [['cartTotal' => 99.99, 'minAmount' => 100.0]];
        yield 'above maximum' => [['cartTotal' => 500.01, 'maxAmount' => 500.0]];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('closedGates')]
    public function testClosedGateHidesEveryMethodWithoutFetchingThem(array $overrides): void
    {
        $fetch = static fn (): PaymentMethods => throw new \LogicException('Methods fetched although a gate is closed.');

        self::assertSame([], (new PaymentRestrictions())->allowedMethods(self::context($overrides), $fetch));
    }

    public function testTotalOnTheLimitsIsAllowed(): void
    {
        $context = self::context(['cartTotal' => 100.0, 'minAmount' => 100.0, 'maxAmount' => 100.0]);

        self::assertSame(['card'], self::allowed($context, ['card']));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function context(array $overrides = []): CheckoutContext
    {
        return new CheckoutContext(...array_merge([
            'moduleActive' => true,
            'hasApiKey' => true,
            'currencyAllowed' => true,
            'countryAllowed' => true,
            'carrierAllowed' => true,
            'cartTotal' => 250.0,
            'minAmount' => null,
            'maxAmount' => null,
            'enabledMethods' => ['card', 'mobilepay', 'anyday'],
        ], $overrides));
    }

    /**
     * @param list<string> $available
     *
     * @return list<string>
     */
    private static function allowed(CheckoutContext $context, array $available): array
    {
        return (new PaymentRestrictions())->allowedMethods($context, static fn (): PaymentMethods => PaymentMethods::fromArray(['methods' => $available]));
    }
}
