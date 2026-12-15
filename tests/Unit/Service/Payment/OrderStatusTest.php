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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Payment;

use PensoPay\PrestaShop\Service\Payment\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    private const FAILED = [6, 8];
    private const REVIEW = 15;

    /**
     * @return iterable<string, array{int|null, string|null, OrderStatus}>
     */
    public static function states(): iterable
    {
        yield 'no payment started' => [null, null, OrderStatus::None];
        yield 'paying, no order yet' => [null, 'pending', OrderStatus::Pending];
        yield 'authorized, order not created yet' => [null, 'authorized', OrderStatus::Pending];
        yield 'payment cancelled' => [null, 'canceled', OrderStatus::Failed];
        yield 'card rejected' => [null, 'rejected', OrderStatus::Failed];
        yield 'order cancelled' => [6, 'authorized', OrderStatus::Failed];
        yield 'payment review needed' => [self::REVIEW, 'authorized', OrderStatus::Paid];
        // Shipped or refunded orders were paid first.
        yield 'shipped' => [4, 'captured', OrderStatus::Paid];
    }

    #[DataProvider('states')]
    public function testMapsOrderAndTransactionState(?int $orderState, ?string $transactionState, OrderStatus $expected): void
    {
        self::assertSame($expected, OrderStatus::of($orderState, $transactionState, self::FAILED));
    }

    /**
     * @return iterable<string, array{OrderStatus, string}>
     */
    public static function pollStatuses(): iterable
    {
        yield 'paid' => [OrderStatus::Paid, 'paid'];
        yield 'failed' => [OrderStatus::Failed, 'failed'];
        // The polling page keeps waiting; the return page sorts out a missing order on reload.
        yield 'no order' => [OrderStatus::None, 'pending'];
    }

    #[DataProvider('pollStatuses')]
    public function testPollStatusMatchesProcessingScript(OrderStatus $status, string $expected): void
    {
        self::assertSame($expected, $status->pollStatus());
    }
}
