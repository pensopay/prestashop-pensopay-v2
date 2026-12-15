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
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\Service\Payment\CancelAction;
use PensoPay\PrestaShop\Service\Payment\CancelDecision;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The cancel page's work: check the payment at pensopay, stop it if still pending, close the order and give the cart back.
 */
final class CancelHandler
{
    /**
     * @param PensopayClient|null $client null creates one from the module settings when first needed
     */
    public function __construct(
        private readonly \PaymentModule $module,
        private readonly \Context $context,
        private readonly TransactionRepository $transactions = new TransactionRepository(),
        private ?PensopayClient $client = null,
    ) {
    }

    /**
     * @throws \RuntimeException when the pending state is not installed
     */
    public function handle(VerifiedReturn $verified, \Order $order): CancelAction
    {
        $transaction = $this->transactions->findByReference((string) $order->reference);
        $local = OrderStatusReader::of($order, $transaction);
        $paymentId = $transaction?->paymentId;
        $remote = $paymentId !== null ? $this->fetchState($paymentId) : null;

        $action = CancelDecision::decide($local, $remote);
        if ($action === CancelAction::Confirmation) {
            return $action;
        }

        // Stop the payment, so it can't complete after the customer has left the window.
        if ($paymentId !== null && $remote === PaymentState::Pending) {
            $remote = $this->cancelRemote($paymentId);
            $action = CancelDecision::decide($local, $remote);
            if ($action === CancelAction::Confirmation) {
                return $action;
            }
        }

        $this->closeOrder($order, $remote);
        (new CartRestorer($this->context))->restoreOrLog($verified->cart, 'cancelled pensopay payment');

        return $action;
    }

    private function fetchState(int $paymentId): ?PaymentState
    {
        try {
            return $this->client()->getPayment($paymentId)->state;
        } catch (PensopayException $e) {
            ClientFactory::createLogger()->error('Could not fetch pensopay payment on cancel', ['payment_id' => $paymentId, 'error' => $e::class]);

            return null;
        }
    }

    // Cancel can lose a race with an authorization, so a refused cancel reads the state again.
    private function cancelRemote(int $paymentId): ?PaymentState
    {
        try {
            return $this->client()->cancelPayment($paymentId)->state;
        } catch (PensopayException $e) {
            ClientFactory::createLogger()->error('Could not cancel pensopay payment', ['payment_id' => $paymentId, 'error' => $e::class]);

            return $this->fetchState($paymentId);
        }
    }

    /**
     * @throws PensopayException e.g. no API key configured
     */
    private function client(): PensopayClient
    {
        return $this->client ??= ClientFactory::create((string) $this->module->version);
    }

    // Core has no "cancelled by customer" state that also returns stock, so the merchant gets a note instead.
    // In the shop's default language, since the customer's may differ.
    private function cancelNote(): string
    {
        $language = new \Language((int) \Configuration::get('PS_LANG_DEFAULT'));

        return $this->context->getTranslator()->trans('Canceled by the customer in the pensopay payment window.', [], 'Modules.Pensopay.Admin', (string) $language->locale ?: null);
    }

    private function closeOrder(\Order $order, ?PaymentState $remote): void
    {
        if (!CancelDecision::closesOrder($remote)) {
            ClientFactory::createLogger()->error('Left order awaiting payment: pensopay did not confirm the payment is closed', [
                'reference' => (string) $order->reference,
                'state' => $remote?->value,
            ]);

            return;
        }

        try {
            (new PendingOrderCanceller())->cancel((string) $order->reference, $this->cancelNote());
        } catch (\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not cancel order', ['reference' => (string) $order->reference, 'message' => $e->getMessage()]);
        }
    }
}
