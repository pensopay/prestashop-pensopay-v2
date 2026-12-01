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

namespace PensoPay\PrestaShop\Api;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SecretMask
{
    public const MASK = '****';

    // The last characters let support tell keys apart. Short secrets are fully masked.
    private const VISIBLE_CHARS = 4;
    private const MIN_LENGTH_FOR_HINT = 16;

    private function __construct()
    {
    }

    public static function mask(#[\SensitiveParameter] ?string $secret): ?string
    {
        if ($secret === null) {
            return null;
        }

        if (strlen($secret) <= self::MIN_LENGTH_FOR_HINT) {
            return self::MASK;
        }

        return self::MASK . substr($secret, -self::VISIBLE_CHARS);
    }
}
