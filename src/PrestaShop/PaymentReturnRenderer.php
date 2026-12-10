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
use PensoPay\PrestaShop\Service\Payment\OrderStatus;
use PensoPay\PrestaShop\Service\Payment\PaymentReturnView;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The pensopay box on core's order confirmation page (hookDisplayPaymentReturn).
 */
final class PaymentReturnRenderer
{
    // The customer waits for this page, so give up sooner than the default.
    private const API_TIMEOUT = 5.0;

    public function __construct(
        private readonly \Module $module,
        private readonly \Context $context,
        private readonly PaymentAttemptRepository $attempts = new PaymentAttemptRepository(),
    ) {
    }

    /**
     * @return string empty when the page should show nothing
     */
    public function render(\Order $order): string
    {
        $smarty = $this->context->smarty;
        if ($smarty === null) {
            return '';
        }

        try {
            $status = OrderStatusReader::of($order);
        } catch (\RuntimeException $e) {
            ClientFactory::createLogger()->error('Could not read order status for confirmation page', ['message' => $e->getMessage(), 'order' => (int) $order->id]);

            return '';
        }

        $view = PaymentReturnView::create($status, $status === OrderStatus::Paid ? $this->loadPayment($order) : null);
        if ($view === null) {
            return '';
        }

        $smarty->assign('pensopay_payment_return', $this->templateVars($view));

        return (string) $this->module->fetch('module:pensopay/views/templates/hook/payment_return.tpl');
    }

    // Any failure only costs the details, never the confirmation page.
    private function loadPayment(\Order $order): ?Payment
    {
        try {
            $attempt = $this->attempts->findByOrderId((int) $order->id);
            if ($attempt === null || $attempt->paymentId === null) {
                return null;
            }

            return ClientFactory::create((string) $this->module->version, self::API_TIMEOUT)->getPayment($attempt->paymentId);
        } catch (\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not load pensopay payment for confirmation page', [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'order' => (int) $order->id,
            ]);

            return null;
        }
    }

    /**
     * @return array{pending: bool, title: string, message: string|null, details: list<array{label: string, value: string}>}
     */
    private function templateVars(PaymentReturnView $view): array
    {
        $translator = $this->context->getTranslator();
        $title = $translator->trans('Payment details', [], 'Modules.Pensopay.Shop');

        if ($view->pending) {
            return ['pending' => true, 'title' => $title, 'message' => (new ReturnMessages($this->context))->processingTimeout(), 'details' => []];
        }

        $method = $view->methodLabel ?? ($view->card ? $translator->trans('Card', [], 'Modules.Pensopay.Shop') : null);
        $status = match ($view->status) {
            PaymentReturnView::STATUS_AUTHORIZED => $translator->trans('Authorized – the amount will be charged when your order is shipped', [], 'Modules.Pensopay.Shop'),
            PaymentReturnView::STATUS_CAPTURED => $translator->trans('Captured', [], 'Modules.Pensopay.Shop'),
            default => null,
        };

        $details = [];
        if ($method !== null) {
            $details[] = ['label' => $translator->trans('Payment method', [], 'Modules.Pensopay.Shop'), 'value' => $method];
        }
        if ($view->reference !== null) {
            $details[] = ['label' => $translator->trans('Transaction reference', [], 'Modules.Pensopay.Shop'), 'value' => $view->reference];
        }
        if ($status !== null) {
            $details[] = ['label' => $translator->trans('Payment status', [], 'Modules.Pensopay.Shop'), 'value' => $status];
        }

        return [
            'pending' => false,
            'title' => $title,
            'message' => $details === [] ? $translator->trans('Your payment has been received.', [], 'Modules.Pensopay.Shop') : null,
            'details' => $details,
        ];
    }
}
