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
use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Service\Callback\Payment\CapturedHandler;
use PensoPay\PrestaShop\Tests\Unit\Api\Log\MemoryLogger;
use PHPUnit\Framework\TestCase;

final class CapturedHandlerTest extends TestCase
{
    public function testCreatesOrderThenSyncsCapture(): void
    {
        $orders = new RecordingOrderCreator();
        $sync = new RecordingOrderSync();

        (new CapturedHandler($orders, $sync, new MemoryLogger()))->handle(self::capturedCallback(self::fixture()));

        self::assertCount(1, $orders->payments);
        self::assertCount(1, $sync->synced);
        self::assertSame(PaymentState::Captured, $sync->synced[0][0]);
        self::assertSame(1100000123, $sync->synced[0][1]->id);
    }

    public function testIgnoresUnreadablePayment(): void
    {
        $orders = new RecordingOrderCreator();
        $sync = new RecordingOrderSync();
        $logger = new MemoryLogger();

        (new CapturedHandler($orders, $sync, $logger))->handle(self::capturedCallback([]));

        self::assertSame([], $orders->payments);
        self::assertSame([], $sync->synced);
        self::assertSame('error', $logger->entries[0]['level']);
    }

    // The retry must still find the amounts unsaved, or it has nothing to move the new order with.
    public function testCreationFailureSkipsSync(): void
    {
        $sync = new RecordingOrderSync();
        $handler = new CapturedHandler(new RecordingOrderCreator(new \RuntimeException('lock timeout')), $sync, new MemoryLogger());

        try {
            $handler->handle(self::capturedCallback(self::fixture()));
            self::fail('Expected the creation failure to propagate');
        } catch (\RuntimeException $e) {
            self::assertSame('lock timeout', $e->getMessage());
        }
        self::assertSame([], $sync->synced);
    }

    // So the endpoint answers 500 and pensopay retries.
    public function testSyncFailurePropagates(): void
    {
        $handler = new CapturedHandler(new RecordingOrderCreator(), new RecordingOrderSync(new \RuntimeException('lock timeout')), new MemoryLogger());

        $this->expectException(\RuntimeException::class);
        $handler->handle(self::capturedCallback(self::fixture()));
    }

    /**
     * @return array<mixed>
     */
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../../../../Fixtures/Api/payment_partially_captured.json'), true);
    }

    /**
     * @param array<mixed> $resource
     */
    private static function capturedCallback(array $resource): Callback
    {
        return new Callback('payment', 'captured', 1100000123, $resource, 'hash');
    }
}
