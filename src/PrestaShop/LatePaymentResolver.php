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

use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\Service\Payment\OrderCreator;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The return page's fallback for a late or blocked callback: asks pensopay about the cart's open payment and creates
 * the order if it is authorized, through the same OrderCreator as the callback.
 */
final class LatePaymentResolver
{
    // The customer waits for this page, so give up sooner than the default.
    private const API_TIMEOUT = 5.0;

    /**
     * @param PensopayClient|null $client null creates one from the module settings when first needed
     */
    public function __construct(
        private readonly \PaymentModule $module,
        private readonly OrderCreator $orders,
        private readonly ApiLogger $logger,
        private readonly TransactionRepository $transactions = new TransactionRepository(),
        private ?PensopayClient $client = null,
    ) {
    }

    /**
     * Never throws: on any error the customer gets the processing page and the callback still creates the order.
     */
    public function resolve(\Cart $cart): void
    {
        $transaction = $this->transactions->findLatestByCart((int) $cart->id);
        if ($transaction === null || $transaction->orderId !== null || $transaction->paymentId === null
            || $transaction->state !== PaymentState::Pending->value) {
            return;
        }

        try {
            $payment = $this->client()->getPayment($transaction->paymentId);
            match ($payment->state) {
                PaymentState::Authorized, PaymentState::Captured => $this->orders->create($payment),
                // Lets the return and status pages show the failure without asking pensopay again.
                PaymentState::Rejected, PaymentState::Canceled, PaymentState::Expired => $this->transactions->updateState(
                    $payment->id,
                    $payment->stateRaw,
                    0,
                    $payment->captured,
                    $payment->refunded
                ),
                default => null,
            };
        } catch (\Exception $e) {
            $this->logger->error('Could not resolve pensopay payment on return', [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'payment_id' => $transaction->paymentId,
            ]);
        }
    }

    /**
     * @throws PensopayException e.g. no API key configured
     */
    private function client(): PensopayClient
    {
        return $this->client ??= ClientFactory::create((string) $this->module->version, self::API_TIMEOUT);
    }
}
