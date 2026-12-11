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
 * The order states that pensopay.php installs. Each constant is the configuration key holding the state's ID.
 */
final class OrderStates
{
    // Duplicated in pensopay.php's ORDER_STATES, which creates the states.
    public const PENDING = 'PENSOPAY_OS_PENDING';
    public const AUTHORIZED = 'PENSOPAY_OS_AUTHORIZED';
    public const REVIEW = 'PENSOPAY_OS_REVIEW';

    /**
     * @param self::PENDING|self::AUTHORIZED|self::REVIEW $key
     *
     * @throws \RuntimeException when the module was installed without the state
     */
    public static function id(string $key, ConfigStore $config = new ConfigurationStore()): int
    {
        $id = (int) $config->get($key);
        if ($id <= 0) {
            throw new \RuntimeException('The pensopay order state ' . $key . ' is not installed. Reinstall the module.');
        }

        return $id;
    }
}
