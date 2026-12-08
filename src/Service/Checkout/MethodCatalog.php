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

namespace PensoPay\PrestaShop\Service\Checkout;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Payment methods the module can show at checkout, in display order.
 * Methods the API returns that are not listed here are never shown.
 */
final class MethodCatalog
{
    // Keep in sync with Pensopay::DEFAULT_ENABLED_METHODS. MethodCatalogTest checks this.
    private const METHODS = [
        'card' => [
            'logos' => [
                'dankort.svg' => 'Dankort',
                'mastercard.svg' => 'Mastercard',
                'maestro.svg' => 'Maestro',
                'americanexpress.svg' => 'American Express',
                'visa.svg' => 'Visa',
                'diners.svg' => 'Diners Club',
                'jcb.svg' => 'JCB',
            ],
            'cta' => 'Pay by card',
        ],
        'mobilepay' => ['logos' => ['mobilepay.svg' => 'MobilePay'], 'cta' => 'Pay with MobilePay'],
        'anyday' => ['logos' => ['anyday-split.svg' => 'Anyday'], 'cta' => 'Pay with Anyday'],
    ];

    /**
     * @return list<string>
     */
    public static function methods(): array
    {
        return array_keys(self::METHODS);
    }

    public static function has(string $method): bool
    {
        return isset(self::METHODS[$method]);
    }

    /**
     * Every logo the method supports: filename in views/img/methods/ => brand name, the logo strip's title. Which ones to show becomes a setting later.
     *
     * @return array<string, string>
     */
    public static function logos(string $method): array
    {
        return self::get($method)['logos'];
    }

    /**
     * English source string. The provider translates it with literal trans() calls so the extractor finds them.
     */
    public static function defaultCta(string $method): string
    {
        return self::get($method)['cta'];
    }

    /**
     * @return array{logos: array<string, string>, cta: string}
     */
    private static function get(string $method): array
    {
        if (!isset(self::METHODS[$method])) {
            throw new \InvalidArgumentException(sprintf('Unknown payment method "%s".', $method));
        }

        return self::METHODS[$method];
    }
}
