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
 * Brings the transaction and its order in line with a captured, refunded or cancelled payment.
 */
interface OrderSync
{
    /**
     * @param PaymentState $event the callback's action: Captured, Refunded or Canceled
     * @param Payment $payment from a verified callback, never from the request
     *
     * @throws \Exception on a temporary failure, such as a lock timeout or a database error: the callback answers 500 so pensopay retries
     */
    public function sync(PaymentState $event, Payment $payment): void;
}
