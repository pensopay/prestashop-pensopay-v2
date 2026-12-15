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

namespace PensoPay\PrestaShop\Service\Payment;

use PensoPay\PrestaShop\Api\Dto\Payment;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Whether an authorized payment matches what the shop asked for. A mismatch still creates the order, in "Payment review needed".
 */
final class AuthorizationCheck
{
    /**
     * Amounts are in minor units. Reference, currency, test mode and amount sent are as stored on the transaction at payment start.
     *
     * @param int $cartTotal now: the customer can change the cart in another tab while paying
     *
     * @return list<string> why the payment doesn't match, for the log and the order's private message; empty when it matches
     */
    public static function mismatches(
        Payment $payment,
        string $reference,
        string $currency,
        bool $testMode,
        int $amountSent,
        int $cartTotal,
    ): array {
        $reasons = [];

        if ($payment->orderId !== $reference) {
            $reasons[] = sprintf('order_id %s does not match the reference %s', $payment->orderId, $reference);
        }
        if (strtoupper($payment->currency) !== strtoupper($currency)) {
            $reasons[] = sprintf('currency %s does not match %s', $payment->currency, $currency);
        }
        // Missing counts as a mismatch: a live order must never be paid with a test payment.
        if ($payment->testmode !== $testMode) {
            $reasons[] = sprintf('test mode %s does not match %s', self::flag($payment->testmode), self::flag($testMode));
        }
        if ($payment->amount !== $amountSent) {
            $reasons[] = sprintf('authorized amount %d does not match the amount sent %d', $payment->amount, $amountSent);
        }
        if ($payment->amount !== $cartTotal) {
            $reasons[] = sprintf('authorized amount %d does not match the cart total %d', $payment->amount, $cartTotal);
        }

        return $reasons;
    }

    private static function flag(?bool $value): string
    {
        return match ($value) {
            true => 'on',
            false => 'off',
            null => 'missing',
        };
    }
}
