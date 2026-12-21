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
use PensoPay\PrestaShop\Service\Callback\Payment\RefundedHandler;
use PensoPay\PrestaShop\Tests\Unit\Api\Log\MemoryLogger;
use PHPUnit\Framework\TestCase;

final class RefundedHandlerTest extends TestCase
{
    public function testSyncsRefund(): void
    {
        $sync = new RecordingOrderSync();

        (new RefundedHandler($sync, new MemoryLogger()))->handle(self::refundedCallback(self::fixture()));

        self::assertCount(1, $sync->synced);
        self::assertSame(PaymentState::Refunded, $sync->synced[0][0]);
        self::assertSame(2500, $sync->synced[0][1]->refunded);
    }

    public function testIgnoresUnreadablePayment(): void
    {
        $sync = new RecordingOrderSync();
        $logger = new MemoryLogger();

        (new RefundedHandler($sync, $logger))->handle(self::refundedCallback([]));

        self::assertSame([], $sync->synced);
        self::assertSame('error', $logger->entries[0]['level']);
    }

    // So the endpoint answers 500 and pensopay retries.
    public function testSyncFailurePropagates(): void
    {
        $handler = new RefundedHandler(new RecordingOrderSync(new \RuntimeException('lock timeout')), new MemoryLogger());

        $this->expectException(\RuntimeException::class);
        $handler->handle(self::refundedCallback(self::fixture()));
    }

    /**
     * @return array<mixed>
     */
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../../../../Fixtures/Api/payment_refunded.json'), true);
    }

    /**
     * @param array<mixed> $resource
     */
    private static function refundedCallback(array $resource): Callback
    {
        return new Callback('payment', 'refunded', 1100000123, $resource, 'hash');
    }
}
