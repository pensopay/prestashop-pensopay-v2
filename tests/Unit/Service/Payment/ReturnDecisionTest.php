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
use PensoPay\PrestaShop\Service\Payment\ReturnAction;
use PensoPay\PrestaShop\Service\Payment\ReturnDecision;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReturnDecisionTest extends TestCase
{
    /**
     * @return iterable<string, array{OrderStatus, ReturnAction}>
     */
    public static function cases(): iterable
    {
        yield 'paid goes to confirmation' => [OrderStatus::Paid, ReturnAction::Confirmation];
        yield 'callback not arrived yet' => [OrderStatus::Pending, ReturnAction::Processing];
        yield 'cancelled order' => [OrderStatus::Failed, ReturnAction::Failed];
        yield 'cart without order' => [OrderStatus::None, ReturnAction::NotFound];
    }

    #[DataProvider('cases')]
    public function testDecides(OrderStatus $status, ReturnAction $expected): void
    {
        self::assertSame($expected, ReturnDecision::decide($status));
    }
}
