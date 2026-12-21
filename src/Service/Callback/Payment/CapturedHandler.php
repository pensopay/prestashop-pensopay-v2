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
use PensoPay\PrestaShop\Service\Payment\OrderCreator;
use PensoPay\PrestaShop\Service\Payment\OrderSync;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * payment.captured: creates the order if payment.authorized didn't, e.g. it kept failing and auto-capture came first,
 * then records the captured amount and moves the order to "Payment accepted".
 */
final class CapturedHandler implements CallbackHandler
{
    public function __construct(
        private readonly OrderCreator $orders,
        private readonly OrderSync $sync,
        private readonly ApiLogger $logger,
    ) {
    }

    /**
     * @throws \Exception from OrderCreator or OrderSync on a temporary failure, so pensopay retries
     */
    public function handle(Callback $callback): void
    {
        $payment = CallbackPayment::read($callback, $this->logger);
        if ($payment === null) {
            return;
        }

        // Usually Exists: the authorized callback or the return page created it.
        $result = $this->orders->create($payment);
        $this->sync->sync(PaymentState::Captured, $payment);
        $this->logger->debug('Handled payment.captured callback', ['payment_id' => $payment->id, 'result' => $result->name]);
    }
}
