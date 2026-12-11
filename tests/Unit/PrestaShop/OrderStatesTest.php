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

use PensoPay\PrestaShop\PrestaShop\OrderStates;
use PensoPay\PrestaShop\Tests\Unit\Service\InMemoryConfigStore;
use PHPUnit\Framework\TestCase;

final class OrderStatesTest extends TestCase
{
    public function testConfigKeysMatchModuleFile(): void
    {
        $module = (string) file_get_contents(dirname(__DIR__, 3) . '/pensopay.php');

        foreach ([OrderStates::PENDING, OrderStates::AUTHORIZED, OrderStates::REVIEW] as $key) {
            self::assertStringContainsString("'" . $key . "' => [", $module);
        }
    }

    public function testThrowsWhenNotInstalled(): void
    {
        $this->expectException(\RuntimeException::class);

        OrderStates::id(OrderStates::PENDING, new InMemoryConfigStore());
    }
}
