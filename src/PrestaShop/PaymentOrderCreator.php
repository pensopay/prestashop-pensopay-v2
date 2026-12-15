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
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;
use PensoPay\PrestaShop\Service\Payment\AuthorizationCheck;
use PensoPay\PrestaShop\Service\Payment\MinorUnits;
use PensoPay\PrestaShop\Service\Payment\OrderCreation;
use PensoPay\PrestaShop\Service\Payment\OrderCreator;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Creates the PrestaShop order once pensopay authorized the payment. Runs without a customer session, so it reads everything from the cart.
 */
final class PaymentOrderCreator implements OrderCreator
{
    // Seconds to wait for the other path (callback or return page) to finish creating the order.
    private const LOCK_TIMEOUT = 10;

    /**
     * @param PensopayClient|null $client null creates one from the module settings when first needed
     */
    public function __construct(
        private readonly \PaymentModule $module,
        private readonly \Context $context,
        private readonly ApiLogger $logger,
        private readonly TransactionRepository $transactions = new TransactionRepository(),
        private ?PensopayClient $client = null,
    ) {
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    public function create(Payment $payment): OrderCreation
    {
        if ($payment->state !== PaymentState::Authorized && $payment->state !== PaymentState::Captured) {
            return OrderCreation::NotAuthorized;
        }

        // The payment ID is saved after the create request, so a callback can arrive before it: fall back to the reference.
        $transaction = $this->transactions->findByPaymentId($payment->id) ?? $this->transactions->findByReference($payment->orderId);
        if ($transaction === null) {
            $this->logger->error('No pensopay transaction for authorized payment', ['payment_id' => $payment->id]);

            return OrderCreation::UnknownPayment;
        }

        // Locks the cart, not the payment: two payments for the same cart must not both create an order.
        $lock = $this->lockName($transaction->cartId);
        $this->acquire($lock);
        try {
            return $this->createLocked($transaction->reference, $payment);
        } finally {
            $this->release($lock);
        }
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    private function createLocked(string $reference, Payment $payment): OrderCreation
    {
        // Read again inside the lock: the other path may have created the order while this one waited.
        $transaction = $this->transactions->findByReference($reference);
        if ($transaction === null) {
            throw new \RuntimeException('pensopay transaction ' . $reference . ' disappeared');
        }
        if ($transaction->orderId !== null) {
            return OrderCreation::Exists;
        }
        if ($transaction->paymentId === null) {
            $this->transactions->attachPaymentId($transaction->reference, $payment->id);
        }

        $cart = new \Cart($transaction->cartId);
        if (!\Validate::isLoadedObject($cart)) {
            throw new \RuntimeException('Cart ' . $transaction->cartId . ' of pensopay transaction ' . $reference . ' not found');
        }

        // Checked here, because validateOrder() die()s on 8.1 when the cart has an order.
        if ($cart->orderExists()) {
            $order = new \Order((int) \Order::getIdByCartId((int) $cart->id));
            // Our own order, if a crash came between validateOrder() and attachOrder().
            if ((string) $order->reference === $transaction->reference) {
                $this->transactions->attachOrder($transaction->id, (int) $order->id);

                return OrderCreation::Exists;
            }

            $this->refuseSecondPayment($payment, $order);

            return OrderCreation::Duplicate;
        }

        // validateOrder() die()s on an inactive module, so fail here instead and let pensopay retry.
        if (!$this->module->active) {
            throw new \RuntimeException('The pensopay module is disabled, so the order for payment ' . $payment->id . ' cannot be created');
        }

        $reasons = AuthorizationCheck::mismatches(
            $payment,
            $transaction->reference,
            $transaction->currency,
            $transaction->testMode,
            $transaction->amount,
            MinorUnits::fromDecimal((float) $cart->getOrderTotal(true, \Cart::BOTH), $transaction->currency)
        );
        if ($reasons !== []) {
            $this->logger->error('pensopay payment does not match the cart, order needs review', [
                'payment_id' => $payment->id,
                'reference' => $transaction->reference,
                'reasons' => $reasons,
            ]);
        }

        // Configuration::get() reads the cart's shop on multistore. validateOrder() sets the context's cart, customer, language, shop and currency itself.
        \Shop::setContext(\Shop::CONTEXT_SHOP, (int) $cart->id_shop);

        $this->module->validateOrder(
            (int) $cart->id,
            OrderStates::id($reasons === [] ? OrderStates::AUTHORIZED : OrderStates::REVIEW),
            $payment->amount / 10 ** MinorUnits::exponent($payment->currency),
            $this->paymentName($transaction->method, $payment->brand),
            // Core saves it as a private message on the order.
            $reasons === [] ? null : 'pensopay: ' . implode('; ', $reasons),
            ['transaction_id' => (string) $payment->id],
            (int) $cart->id_currency,
            false,
            // The cart's own key, so core's secure key check (a die() on mismatch) always passes.
            (string) $cart->secure_key,
            new \Shop((int) $cart->id_shop),
            $transaction->reference
        );

        $this->transactions->attachOrder($transaction->id, (int) $this->module->currentOrder);
        $this->transactions->updateState($payment->id, $payment->stateRaw, $payment->amount, $payment->captured, $payment->refunded);

        return OrderCreation::Created;
    }

    /**
     * The customer paid twice for one cart, e.g. in two payment windows. The second payment gets no order: it is cancelled,
     * and the merchant gets a note in case that fails.
     */
    private function refuseSecondPayment(Payment $payment, \Order $order): void
    {
        $canceled = false;
        try {
            $result = $this->client()->cancelPayment($payment->id);
            $this->transactions->updateState($payment->id, $result->stateRaw, 0, $result->captured, $result->refunded);
            $canceled = $result->state === PaymentState::Canceled;
        } catch (PensopayException|\RuntimeException|\PrestaShopException $e) {
            $this->logger->error('Could not cancel second pensopay payment for cart', ['payment_id' => $payment->id, 'error' => $e::class]);
        }

        $this->logger->error('Refused second pensopay payment for a cart that already has an order', [
            'payment_id' => $payment->id,
            'order' => (int) $order->id,
            'canceled' => $canceled,
        ]);

        $note = $canceled
            ? sprintf('pensopay: a second payment (%d) was authorized for this cart and has been cancelled.', $payment->id)
            : sprintf('pensopay: a second payment (%d) was authorized for this cart and could not be cancelled. Cancel or refund it in the pensopay app.', $payment->id);
        try {
            $message = new \Message();
            $message->id_order = (int) $order->id;
            $message->id_cart = (int) $order->id_cart;
            $message->id_customer = (int) $order->id_customer;
            $message->message = $note;
            $message->private = true;
            $message->add();
        } catch (\PrestaShopException $e) {
            $this->logger->error('Could not add note about second pensopay payment', ['order' => (int) $order->id, 'message' => $e->getMessage()]);
        }
    }

    /**
     * The order's payment text, e.g. "Pensopay Payments (Visa)". Shown in the order list, invoices and order history.
     */
    private function paymentName(string $method, ?string $brand): string
    {
        $label = MethodCatalog::label($method, $brand)
            ?? $this->context->getTranslator()->trans('Card', [], 'Modules.Pensopay.Shop');

        return (string) $this->module->displayName . ' (' . $label . ')';
    }

    // GET_LOCK is server-wide, so the name includes the shop's database; MySQL allows 64 characters.
    private function lockName(int $cartId): string
    {
        return 'pensopay_cart_' . md5(_DB_NAME_ . _DB_PREFIX_) . '_' . $cartId;
    }

    /**
     * @throws \RuntimeException
     */
    private function acquire(string $lock): void
    {
        $acquired = \Db::getInstance()->getValue('SELECT GET_LOCK(\'' . pSQL($lock) . '\', ' . self::LOCK_TIMEOUT . ')', false);
        if ((int) $acquired !== 1) {
            throw new \RuntimeException('Timed out waiting for lock ' . $lock);
        }
    }

    private function release(string $lock): void
    {
        \Db::getInstance()->getValue('SELECT RELEASE_LOCK(\'' . pSQL($lock) . '\')', false);
    }

    /**
     * @throws PensopayException e.g. no API key configured
     */
    private function client(): PensopayClient
    {
        return $this->client ??= ClientFactory::create((string) $this->module->version);
    }
}
