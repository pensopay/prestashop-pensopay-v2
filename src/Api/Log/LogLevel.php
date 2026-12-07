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

namespace PensoPay\PrestaShop\Api\Log;

if (!defined('_PS_VERSION_')) {
    exit;
}

enum LogLevel: string
{
    case Error = 'error';
    case Debug = 'debug';

    // Anything but exactly "debug" is Error, so a broken or missing config never logs bodies.
    public static function fromConfig(?string $value): self
    {
        return $value === self::Debug->value ? self::Debug : self::Error;
    }
}
