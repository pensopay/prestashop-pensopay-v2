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

namespace PensoPay\PrestaShop\Tests\Unit\PrestaShop;

use PensoPay\PrestaShop\PrestaShop\ClientFactory;
use PHPUnit\Framework\TestCase;

final class ClientFactoryTest extends TestCase
{
    public function testConfigKeysMatchModuleFile(): void
    {
        $module = (string) file_get_contents(dirname(__DIR__, 3) . '/pensopay.php');

        $keys = [
            ClientFactory::CONFIG_API_KEY,
            ClientFactory::CONFIG_ENVIRONMENT,
            ClientFactory::CONFIG_API_BASE_URL,
            ClientFactory::CONFIG_PRIVATE_KEY,
            ClientFactory::CONFIG_LOG_LEVEL,
            ClientFactory::CONFIG_ENABLED_METHODS,
            ClientFactory::CONFIG_CTA_TEXT,
            ClientFactory::CONFIG_MIN_AMOUNT,
            ClientFactory::CONFIG_MAX_AMOUNT,
            ClientFactory::CONFIG_METHODS_CACHE,
        ];

        foreach ($keys as $key) {
            self::assertStringContainsString("'" . $key . "'", $module);
        }
    }
}
