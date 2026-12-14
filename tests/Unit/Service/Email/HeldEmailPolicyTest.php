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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Email;

use PensoPay\PrestaShop\Service\Email\EmailAction;
use PensoPay\PrestaShop\Service\Email\HeldEmailPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeldEmailPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool, bool, EmailAction}>
     */
    public static function cases(): iterable
    {
        yield 'confirmation before payment' => ['order_conf', true, false, EmailAction::Hold];
        yield 'merchant alert before payment' => ['new_order', true, false, EmailAction::Hold];
        yield 'confirmation once paid' => ['order_conf', true, true, EmailAction::Send];
        yield 'cancel of an unpaid order' => ['order_canceled', true, false, EmailAction::Drop];
        yield 'cancel of a paid order' => ['order_canceled', true, true, EmailAction::Send];
        yield 'another payment module' => ['order_conf', false, false, EmailAction::Send];
    }

    #[DataProvider('cases')]
    public function testDecides(string $template, bool $isPensopayOrder, bool $hasBeenPaid, EmailAction $expected): void
    {
        self::assertSame($expected, HeldEmailPolicy::decide($template, $isPensopayOrder, $hasBeenPaid));
    }
}
