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

namespace PensoPay\PrestaShop\Service\Callback\Payment;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Service\Callback\CallbackHandler;
use PensoPay\PrestaShop\Service\Payment\OrderSync;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * payment.refunded, also for refunds made in the pensopay app: records the refunded amount. A full refund moves the
 * order to "Refunded"; a partial one adds a private note with the amount.
 */
final class RefundedHandler implements CallbackHandler
{
    public function __construct(
        private readonly OrderSync $sync,
        private readonly ApiLogger $logger,
    ) {
    }

    /**
     * @throws \Exception from OrderSync on a temporary failure, so pensopay retries
     */
    public function handle(Callback $callback): void
    {
        $payment = CallbackPayment::read($callback, $this->logger);
        if ($payment === null) {
            return;
        }

        $this->sync->sync(PaymentState::Refunded, $payment);
        $this->logger->debug('Handled payment.refunded callback', ['payment_id' => $payment->id]);
    }
}
