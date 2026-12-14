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
 * Cancels the orders behind a pensopay reference that are still awaiting payment.
 */
final class PendingOrderCanceller
{
    /**
     * A split cart gives several orders with one reference; all of them are cancelled.
     * Orders in any other state are left alone, so a paid order is never overwritten.
     *
     * @param string|null $note added to the order's internal note, which only the merchant sees
     *
     * @throws \RuntimeException when the pending state is not installed
     * @throws \PrestaShopException
     */
    public function cancel(string $reference, ?string $note = null): void
    {
        $pendingStateId = OrderStates::id(OrderStates::PENDING);
        $cancelledStateId = (int) \Configuration::get('PS_OS_CANCELED');

        $cancelled = false;
        foreach (\Order::getByReference($reference) as $order) {
            if ($order instanceof \Order && (int) $order->current_state === $pendingStateId) {
                if ($note !== null) {
                    $order->note = trim($order->note . "\n" . $note);
                }
                $this->cancelWithoutEmail($order, $cancelledStateId);
                $cancelled = true;
            }
        }

        // Only after a cancel: an order in review keeps its emails, in case the merchant marks it paid.
        if ($cancelled) {
            (new HeldEmailRepository())->discard($reference);
        }
    }

    /**
     * Order::setCurrentState() without its email: the awaiting-payment state sends none, so the customer never
     * heard of this order and an "order canceled" email would only confuse. Core still restores stock and runs hooks.
     *
     * @throws \PrestaShopException
     */
    private function cancelWithoutEmail(\Order $order, int $cancelledStateId): void
    {
        $history = new \OrderHistory();
        $history->id_order = (int) $order->id;
        // A pending order has no invoice, so core reuses its payments, as setCurrentState() would.
        $history->changeIdOrderState($cancelledStateId, $order, !$order->hasInvoice());
        $order->update();
        $history->add();
    }
}
