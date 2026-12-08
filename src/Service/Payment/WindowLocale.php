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
 * Payment window locale from a PrestaShop language locale.
 */
final class WindowLocale
{
    // "da-DK" => "da_DK". Anything else, e.g. "es-419", gives null so the window uses its default language.
    public static function fromPrestaShop(string $locale): ?string
    {
        if (!preg_match('/^([a-z]{2})[-_]([a-z]{2})$/i', trim($locale), $parts)) {
            return null;
        }

        return strtolower($parts[1]) . '_' . strtoupper($parts[2]);
    }
}
