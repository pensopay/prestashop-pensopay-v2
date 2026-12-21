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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Callback\Payment;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Service\Callback\Payment\CapturedHandler;
use PensoPay\PrestaShop\Tests\Unit\Api\Log\MemoryLogger;
use PHPUnit\Framework\TestCase;

final class CapturedHandlerTest extends TestCase
{
    public function testCreatesOrderFromCallbackPayment(): void
    {
        $orders = new RecordingOrderCreator();
        $resource = json_decode((string) file_get_contents(__DIR__ . '/../../../../Fixtures/Api/payment_partially_captured.json'), true);

        (new CapturedHandler($orders, new RecordingOrderSync(), new MemoryLogger()))->handle(self::capturedCallback($resource));

        self::assertCount(1, $orders->payments);
    }

    public function testIgnoresUnreadablePayment(): void
    {
        $orders = new RecordingOrderCreator();
        $logger = new MemoryLogger();

        (new CapturedHandler($orders, new RecordingOrderSync(), $logger))->handle(self::capturedCallback([]));

        self::assertSame([], $orders->payments);
        self::assertSame('error', $logger->entries[0]['level']);
    }

    /**
     * @param array<mixed> $resource
     */
    private static function capturedCallback(array $resource): Callback
    {
        return new Callback('payment', 'captured', 1100000123, $resource, 'hash');
    }
}
