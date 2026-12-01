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

/**
 * Version of the Pensopay API that the module targets.
 */
final class ApiVersion
{
    /**
     * Major API version, part of the base URL.
     */
    public const VERSION = 'v2';

    /**
     * Dated API version sent in the "pensopay-version" header on every request.
     *
     * Pinned so response shapes do not change when pensopay changes the default
     * version of an API key. Raise it deliberately, after checking the changelog
     * and updating the response fixtures in tests/Fixtures/Api.
     */
    public const HEADER_VERSION = '2026-08.knut';

    /**
     * Name of the request header that selects the dated API version.
     */
    public const HEADER_NAME = 'pensopay-version';
}
