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

namespace PensoPay\PrestaShop\Service;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Persistent key-value storage, so services can be tested without PrestaShop's Configuration.
 */
interface ConfigStore
{
    public function get(string $key): ?string;

    public function set(string $key, string $value): void;
}
