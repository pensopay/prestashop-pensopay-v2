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
 * The ID of one payment attempt: sent as the pensopay order_id, and later the order reference.
 * 9 characters, because PS 8.x stores order references as varchar(9).
 */
final class PaymentIdBuilder
{
    public const LENGTH = 9;

    // Like core's references, without look-alikes (0/O, 1/I).
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const MAX_TRIES = 5;

    /**
     * @param callable(string): bool $exists whether a transaction or order already uses the ID
     *
     * @throws \RuntimeException when every try clashed
     */
    public static function build(callable $exists): string
    {
        for ($try = 0; $try < self::MAX_TRIES; ++$try) {
            $id = self::random();
            if (!$exists($id)) {
                return $id;
            }
        }

        throw new \RuntimeException('Could not find an unused pensopay payment ID');
    }

    private static function random(): string
    {
        $last = strlen(self::ALPHABET) - 1;
        $id = '';
        for ($i = 0; $i < self::LENGTH; ++$i) {
            $id .= self::ALPHABET[random_int(0, $last)];
        }

        return $id;
    }
}
