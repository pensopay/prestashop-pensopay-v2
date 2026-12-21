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

namespace PensoPay\PrestaShop\Service\Payment;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Converts amounts to the API's minor units by ISO 4217 exponent.
 * Not PrestaShop's Currency::precision: that is a display setting the merchant can change.
 */
final class MinorUnits
{
    private const ZERO_DECIMALS = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const THREE_DECIMALS = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    public static function fromDecimal(float $amount, string $currency): int
    {
        return (int) round($amount * 10 ** self::exponent($currency));
    }

    // E.g. "25.00 DKK", for order notes. Integer maths, so no float rounding.
    public static function format(int $amount, string $currency): string
    {
        $exponent = self::exponent($currency);
        $currency = strtoupper($currency);
        if ($exponent === 0) {
            return $amount . ' ' . $currency;
        }

        $divisor = 10 ** $exponent;
        $sign = $amount < 0 ? '-' : '';
        $amount = abs($amount);

        return $sign . intdiv($amount, $divisor) . '.' . str_pad((string) ($amount % $divisor), $exponent, '0', STR_PAD_LEFT) . ' ' . $currency;
    }

    public static function exponent(string $currency): int
    {
        $currency = strtoupper($currency);

        return match (true) {
            in_array($currency, self::ZERO_DECIMALS, true) => 0,
            in_array($currency, self::THREE_DECIMALS, true) => 3,
            default => 2,
        };
    }
}
