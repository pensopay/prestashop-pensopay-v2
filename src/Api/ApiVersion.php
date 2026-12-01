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

final class ApiVersion
{
    public const VERSION = 'v2';

    // Pinned so responses don't change with the key's default version. Update the fixtures when raising it.
    public const HEADER_VERSION = '2026-08.knut';

    public const HEADER_NAME = 'pensopay-version';
}
