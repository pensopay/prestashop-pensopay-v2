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

use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\Service\Payment\CancelAction;
use PensoPay\PrestaShop\Service\Payment\CancelDecision;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The cancel page's work: check the cart's payment at pensopay and stop it if still pending.
 * No order exists before authorization, so there is nothing to close and the cart stays as it was.
 */
final class CancelHandler
{
    /**
     * @param PensopayClient|null $client null creates one from the module settings when first needed
     */
    public function __construct(
        private readonly \PaymentModule $module,
        private readonly TransactionRepository $transactions = new TransactionRepository(),
        private ?PensopayClient $client = null,
    ) {
    }

    public function handle(VerifiedReturn $verified): CancelAction
    {
        $transaction = $this->transactions->findLatestByCart((int) $verified->cart->id);
        $local = OrderStatusReader::of($verified->order, $transaction);
        $paymentId = $verified->order === null ? $transaction?->paymentId : null;
        $remote = $paymentId !== null ? $this->fetch($paymentId) : null;

        $action = CancelDecision::decide($local, $remote?->state);
        if ($action === CancelAction::Confirmation || $paymentId === null) {
            return $action;
        }

        // Stop the payment, so it can't complete after the customer has left the window.
        if ($remote?->state === PaymentState::Pending) {
            $remote = $this->cancelRemote($paymentId);
            $action = CancelDecision::decide($local, $remote?->state);
        }

        // Saved, so the return and status pages show the failure without asking pensopay again.
        if ($remote !== null && in_array($remote->state, [PaymentState::Canceled, PaymentState::Rejected, PaymentState::Expired], true)) {
            $this->saveState($remote);
        }

        return $action;
    }

    private function fetch(int $paymentId): ?Payment
    {
        try {
            return $this->client()->getPayment($paymentId);
        } catch (PensopayException $e) {
            ClientFactory::createLogger()->error('Could not fetch pensopay payment on cancel', ['payment_id' => $paymentId, 'error' => $e::class]);

            return null;
        }
    }

    // Cancel can lose a race with an authorization, so a refused cancel reads the payment again.
    private function cancelRemote(int $paymentId): ?Payment
    {
        try {
            return $this->client()->cancelPayment($paymentId);
        } catch (PensopayException $e) {
            ClientFactory::createLogger()->error('Could not cancel pensopay payment', ['payment_id' => $paymentId, 'error' => $e::class]);

            return $this->fetch($paymentId);
        }
    }

    private function saveState(Payment $payment): void
    {
        try {
            $this->transactions->updateState($payment->id, $payment->stateRaw, 0, $payment->captured, $payment->refunded);
        } catch (\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not save cancelled pensopay payment', ['payment_id' => $payment->id, 'message' => $e->getMessage()]);
        }
    }

    /**
     * @throws PensopayException e.g. no API key configured
     */
    private function client(): PensopayClient
    {
        return $this->client ??= ClientFactory::create((string) $this->module->version);
    }
}
