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
 * The pensopay order_id for one payment attempt, e.g. "ps42-2-k7f3".
 * The random part keeps it unique after a reinstall resets the attempt counter, or when shops share an account.
 */
final class OrderReference
{
    private const RANDOM_CHARS = 'abcdefghijklmnopqrstuvwxyz0123456789';

    private const RANDOM_LENGTH = 4;

    public static function build(int $cartId, int $attempt, string $random): string
    {
        return sprintf('ps%d-%d-%s', $cartId, $attempt, $random);
    }

    public static function generateRandom(): string
    {
        $random = '';
        for ($i = 0; $i < self::RANDOM_LENGTH; ++$i) {
            $random .= self::RANDOM_CHARS[random_int(0, strlen(self::RANDOM_CHARS) - 1)];
        }

        return $random;
    }
}
