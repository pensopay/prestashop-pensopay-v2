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

namespace PensoPay\PrestaShop\PrestaShop;

use PensoPay\PrestaShop\Service\ConfigStore;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Reads and writes in the current shop context.
 */
final class ConfigurationStore implements ConfigStore
{
    public function get(string $key): ?string
    {
        $value = \Configuration::get($key);

        return is_string($value) ? $value : null;
    }

    public function set(string $key, string $value): void
    {
        \Configuration::updateValue($key, $value);
    }
}
