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

namespace PensoPay\PrestaShop\Tests\Integration;

use PensoPay\PrestaShop\Api\Exception\AuthenticationException;
use PHPUnit\Framework\TestCase;

/**
 * Calls the real API. Runs only when PENSOPAY_TEST_API_KEY is set.
 */
final class AccountIntegrationTest extends TestCase
{
    use IntegrationClient;

    public function testGetAccount(): void
    {
        $account = self::client()->getAccount();

        self::assertGreaterThan(0, $account->id);
        self::assertNotSame('', $account->name);
    }

    public function testGetMethods(): void
    {
        // Parsing succeeding is the point: the real response matches the schema.
        self::assertIsList(self::client()->getMethods()->all());
    }

    public function testInvalidKeyIsRejected(): void
    {
        $this->expectException(AuthenticationException::class);

        self::client('invalid-key-for-integration-test')->getAccount();
    }
}
