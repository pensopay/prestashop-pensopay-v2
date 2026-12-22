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

use PensoPay\PrestaShop\Service\Payment\OrderStage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderStageTest extends TestCase
{
    // PrestaShop's default IDs: payment accepted 2, shipped 4, delivered 5, cancelled 6, refunded 7. 14 is the module's authorized state.
    private const STATE_IDS = [
        'authorized' => [14],
        'captured' => [2, 3],
        'refunded' => [7],
        'cancelled' => [6],
        'shipped' => [4, 5],
        'backorder' => [9, 12],
    ];

    /**
     * @return iterable<string, array{int, OrderStage}>
     */
    public static function states(): iterable
    {
        yield 'authorized' => [14, OrderStage::Authorized];
        yield 'payment accepted' => [2, OrderStage::Captured];
        yield 'on backorder (not paid)' => [12, OrderStage::Backorder];
        yield 'delivered counts as shipped' => [5, OrderStage::Shipped];
        yield 'processing in progress counts as captured' => [3, OrderStage::Captured];
        yield 'review needed or set by hand' => [16, OrderStage::Other];
    }

    #[DataProvider('states')]
    public function testMapsOrderStateToStage(int $stateId, OrderStage $expected): void
    {
        self::assertSame($expected, OrderStage::of($stateId, self::STATE_IDS));
    }
}
