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

namespace PensoPay\PrestaShop\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One row of the pensopay_transaction table. Amounts are in minor units.
 */
final class Transaction
{
    /**
     * @param string $reference the pensopay order_id, and the order reference once the order exists
     * @param int|null $orderId null until the payment is authorized and the order created
     * @param int|null $paymentId null until pensopay accepted the create request
     * @param int $amount the amount sent to pensopay at payment start
     */
    public function __construct(
        public readonly int $id,
        public readonly string $reference,
        public readonly int $cartId,
        public readonly ?int $orderId,
        public readonly int $shopId,
        public readonly ?int $paymentId,
        public readonly string $method,
        public readonly string $state,
        public readonly int $amount,
        public readonly int $amountAuthorized,
        public readonly int $amountCaptured,
        public readonly int $amountRefunded,
        public readonly string $currency,
        public readonly bool $testMode,
    ) {
    }
}
