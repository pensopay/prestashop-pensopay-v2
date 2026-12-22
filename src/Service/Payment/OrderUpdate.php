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
 * What a captured, refunded or cancelled callback does to an existing order: move it, add a private note, or nothing.
 */
final class OrderUpdate
{
    private function __construct(
        public readonly ?OrderStage $moveTo,
        public readonly ?string $note,
    ) {
    }

    /**
     * @param PaymentState $event the callback's action: Captured, Refunded or Canceled
     * @param int $previousCaptured the transaction's amounts before this callback, in minor units
     */
    public static function decide(PaymentState $event, OrderStage $stage, Payment $payment, int $previousCaptured, int $previousRefunded): self
    {
        return match ($event) {
            PaymentState::Captured => self::captured($stage, $payment, $previousCaptured),
            PaymentState::Refunded => self::refunded($stage, $payment, $previousRefunded),
            PaymentState::Canceled => self::canceled($stage),
            default => self::nothing(),
        };
    }

    public function isNothing(): bool
    {
        return $this->moveTo === null && $this->note === null;
    }

    private static function captured(OrderStage $stage, Payment $payment, int $previousCaptured): self
    {
        // Moved by stage, not by the new amount: order creation may already have saved it, e.g. an auto-captured payment.
        if ($payment->captured > 0 && OrderTransition::allows($stage, PaymentState::Captured)) {
            // "Payment accepted" alone hides that only part was captured.
            $note = $payment->captured < $payment->amount
                ? sprintf(
                    'pensopay: %s of %s captured.',
                    MinorUnits::format($payment->captured, $payment->currency),
                    MinorUnits::format($payment->amount, $payment->currency)
                )
                : null;

            return new self(OrderStage::Captured, $note);
        }

        $amount = $payment->captured - $previousCaptured;
        // Nothing new: a repeat, or an older callback arriving after a newer one.
        if ($amount <= 0) {
            return self::nothing();
        }

        return new self(null, sprintf(
            'pensopay: %s captured (total captured %s).',
            MinorUnits::format($amount, $payment->currency),
            MinorUnits::format($payment->captured, $payment->currency)
        ));
    }

    private static function refunded(OrderStage $stage, Payment $payment, int $previousRefunded): self
    {
        $full = $payment->captured > 0 && $payment->refunded >= $payment->captured;
        if ($full && OrderTransition::allows($stage, PaymentState::Refunded)) {
            return new self(OrderStage::Refunded, null);
        }

        $amount = $payment->refunded - $previousRefunded;
        if ($amount <= 0) {
            return self::nothing();
        }

        return new self(null, sprintf(
            'pensopay: %s refunded (total refunded %s).',
            MinorUnits::format($amount, $payment->currency),
            MinorUnits::format($payment->refunded, $payment->currency)
        ));
    }

    // A cancel has no amount, so a repeat is recognised by the order already being cancelled.
    private static function canceled(OrderStage $stage): self
    {
        if ($stage === OrderStage::Cancelled) {
            return self::nothing();
        }
        if (OrderTransition::allows($stage, PaymentState::Canceled)) {
            return new self(OrderStage::Cancelled, null);
        }

        return new self(null, 'pensopay: the payment was cancelled, but the order was not changed because of its current state. Check the order.');
    }

    private static function nothing(): self
    {
        return new self(null, null);
    }
}
