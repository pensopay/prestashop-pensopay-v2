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
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Service\Payment\OrderSync;
use PensoPay\PrestaShop\Service\Payment\OrderUpdate;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Applies captured, refunded and cancelled payments to the transaction and its order. OrderUpdate decides what changes.
 */
final class PaymentOrderSync implements OrderSync
{
    public function __construct(
        private readonly ApiLogger $logger,
        private readonly TransactionRepository $transactions = new TransactionRepository(),
        private readonly CartLock $lock = new CartLock(),
        private readonly OrderNote $notes = new OrderNote(),
    ) {
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    public function sync(PaymentState $event, Payment $payment): void
    {
        // The payment ID is saved after the create request, so a callback can arrive before it: fall back to the reference.
        $transaction = $this->transactions->findByPaymentId($payment->id) ?? $this->transactions->findByReference($payment->orderId);
        if ($transaction === null) {
            $this->logger->error('No pensopay transaction for payment', ['payment_id' => $payment->id, 'event' => $event->value]);

            return;
        }

        // The same lock as order creation, so this waits for an order that is still being created.
        $this->lock->run($transaction->cartId, fn () => $this->syncLocked($transaction->reference, $event, $payment));
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    private function syncLocked(string $reference, PaymentState $event, Payment $payment): void
    {
        // Read again inside the lock: the amounts and order may have changed while this one waited.
        $transaction = $this->transactions->findByReference($reference);
        if ($transaction === null) {
            throw new \RuntimeException('pensopay transaction ' . $reference . ' disappeared');
        }
        if ($transaction->paymentId === null) {
            $this->transactions->attachPaymentId($transaction->reference, $payment->id);
        }

        $context = ['payment_id' => $payment->id, 'event' => $event->value, 'order' => $transaction->orderId];

        // E.g. a payment cancelled before it was authorized: there is no order, only the transaction to update.
        if ($transaction->orderId !== null) {
            $this->updateOrder($transaction, $event, $payment, $context);
        }

        // Saved last: if the order change fails, the retry still sees the old amounts and makes it again.
        $this->transactions->recordState($payment);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    private function updateOrder(Transaction $transaction, PaymentState $event, Payment $payment, array $context): void
    {
        $order = new \Order((int) $transaction->orderId);
        if (!\Validate::isLoadedObject($order)) {
            // Deleted by the merchant: a retry won't bring it back.
            $this->logger->error('Order of pensopay transaction not found', $context);

            return;
        }

        // A cart PrestaShop split by carrier has one order per package, all with the same reference and paid by this one payment.
        foreach (\Order::getByReference((string) $order->reference) as $sibling) {
            if ($sibling instanceof \Order && (int) $sibling->id !== (int) $order->id) {
                $this->updateOne($sibling, $transaction, $event, $payment, ['order' => (int) $sibling->id] + $context);
            }
        }
        $this->updateOne($order, $transaction, $event, $payment, $context);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    private function updateOne(\Order $order, Transaction $transaction, PaymentState $event, Payment $payment, array $context): void
    {
        // Configuration::get() and the status emails read the order's shop on multistore.
        \Shop::setContext(\Shop::CONTEXT_SHOP, (int) $order->id_shop);

        $stage = OrderStageReader::of($order);
        $update = OrderUpdate::decide($event, $stage, $payment, $transaction->amountCaptured, $transaction->amountRefunded);

        if ($update->moveTo !== null) {
            // PrestaShop's own state change: emails, hooks, and stock back on cancel. Returns nothing on success, so no check.
            $order->setCurrentState(OrderStageReader::stateId($update->moveTo));
        }
        if ($update->note !== null) {
            $this->notes->add($order, $update->note);
        }

        $this->logger->debug('Synced pensopay payment to order', $context + [
            'stage' => $stage->value,
            'moved_to' => $update->moveTo?->value,
            'noted' => $update->note !== null,
        ]);
    }
}
