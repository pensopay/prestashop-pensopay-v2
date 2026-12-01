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
 * The environment the module processes payments in.
 *
 * pensopay API v2 has one base URL for both environments. Test payments are
 * created with the "testmode" flag, so this value decides that flag rather than
 * which host requests go to.
 */
enum Environment: string
{
    case Live = 'live';
    case Test = 'test';

    /**
     * Reads the environment from a stored configuration value.
     *
     * Only the exact value "live" selects Live. Anything else, including a
     * missing, empty or garbled value, falls back to Test, so a broken
     * configuration can never start taking real payments.
     */
    public static function fromConfig(?string $value): self
    {
        return $value === self::Live->value ? self::Live : self::Test;
    }

    public function isTest(): bool
    {
        return $this === self::Test;
    }
}
