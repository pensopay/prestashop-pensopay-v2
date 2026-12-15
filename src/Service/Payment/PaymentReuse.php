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
use PensoPay\PrestaShop\Api\Dto\PaymentState;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Whether a new payment start can send the customer back to the cart's open payment instead of creating another one.
 * The order is built from the cart at authorization, so a swapped product at the same total doesn't matter.
 */
final class PaymentReuse
{
    /**
     * @param string $previousMethod the method the open payment was created for; a payment allows only that one
     * @param int $amount the current cart total, in minor units
     */
    public static function canReuse(
        Payment $payment,
        string $previousMethod,
        string $method,
        int $amount,
        string $currency,
        bool $testMode,
    ): bool {
        return $payment->state === PaymentState::Pending
            && $previousMethod === $method
            && $payment->amount === $amount
            && strtoupper($payment->currency) === strtoupper($currency)
            // The merchant may have switched environment since.
            && $payment->testmode === $testMode
            && str_starts_with($payment->link, 'https://');
    }
}
