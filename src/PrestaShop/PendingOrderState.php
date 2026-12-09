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
 * The "Awaiting payment" order state that pensopay.php installs.
 */
final class PendingOrderState
{
    // Duplicated in pensopay.php, which creates the state.
    public const CONFIG_KEY = 'PENSOPAY_OS_PENDING';

    /**
     * @throws \RuntimeException when the module was installed without the state
     */
    public static function id(ConfigStore $config = new ConfigurationStore()): int
    {
        $id = (int) $config->get(self::CONFIG_KEY);
        if ($id <= 0) {
            throw new \RuntimeException('The pensopay order state is not installed. Reinstall the module.');
        }

        return $id;
    }
}
