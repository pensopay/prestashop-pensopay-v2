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
use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What the order confirmation page shows about the pensopay payment. Untranslated; the renderer adds the texts.
 */
final class PaymentReturnView
{
    public const STATUS_AUTHORIZED = 'authorized';
    public const STATUS_CAPTURED = 'captured';

    /**
     * @param string|null $methodLabel brand name, e.g. "Visa"; null with $card true means a card of unknown brand
     * @param string|null $status one of the STATUS_ constants, null when there is nothing useful to tell
     */
    private function __construct(
        public readonly bool $pending,
        public readonly ?string $methodLabel,
        public readonly bool $card,
        public readonly ?string $reference,
        public readonly ?string $status,
    ) {
    }

    /**
     * @param Payment|null $payment null when it could not be loaded; a paid order then gets a box without details
     *
     * @return self|null null when the page should show nothing, e.g. for a cancelled order
     */
    public static function create(OrderStatus $orderStatus, ?Payment $payment): ?self
    {
        return match ($orderStatus) {
            OrderStatus::Pending => new self(true, null, false, null, null),
            OrderStatus::Paid => self::paid($payment),
            OrderStatus::Failed, OrderStatus::None => null,
        };
    }

    private static function paid(?Payment $payment): self
    {
        if ($payment === null) {
            return new self(false, null, false, null, null);
        }

        $method = $payment->method;

        return new self(
            false,
            $method !== null ? MethodCatalog::label($method, $payment->brand) : null,
            $method === 'card',
            $payment->reference ?? (string) $payment->id,
            self::status($payment),
        );
    }

    // pensopay reports a partial capture as captured too. Refunds etc. aren't news on a confirmation page.
    private static function status(Payment $payment): ?string
    {
        return match ($payment->state) {
            PaymentState::Authorized => self::STATUS_AUTHORIZED,
            PaymentState::Captured => self::STATUS_CAPTURED,
            default => null,
        };
    }
}
