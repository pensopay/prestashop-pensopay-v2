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
 * The module's order states. Each constant is the configuration key holding the state's ID.
 */
final class OrderStates
{
    public const PENDING = 'PENSOPAY_OS_PENDING';
    public const AUTHORIZED = 'PENSOPAY_OS_AUTHORIZED';
    // The callback did not match the order (amount, currency or test mode).
    public const REVIEW = 'PENSOPAY_OS_REVIEW';

    /**
     * What Installer creates. Literal names, since the module's translations may not be loaded yet during install.
     * paid also sets logable, which counts the order in statistics.
     */
    public const DEFINITIONS = [
        self::PENDING => [
            'names' => ['en' => 'Awaiting pensopay payment', 'da' => 'Afventer pensopay-betaling'],
            'color' => '#4169E1',
            'paid' => false,
        ],
        self::AUTHORIZED => [
            'names' => ['en' => 'Payment authorized', 'da' => 'Betaling autoriseret'],
            'color' => '#32CD32',
            'paid' => true,
        ],
        self::REVIEW => [
            'names' => ['en' => 'Payment review needed', 'da' => 'Betaling skal kontrolleres'],
            'color' => '#FF8C00',
            'paid' => false,
        ],
    ];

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
