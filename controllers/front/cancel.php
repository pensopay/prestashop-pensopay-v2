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
use PensoPay\PrestaShop\PrestaShop\CancelHandler;
use PensoPay\PrestaShop\PrestaShop\CartRestorer;
use PensoPay\PrestaShop\PrestaShop\ReturnMessages;
use PensoPay\PrestaShop\PrestaShop\ReturnRequestVerifier;
use PensoPay\PrestaShop\Service\Payment\CancelAction;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The payment window's cancel URL. Logic belongs in CancelHandler.
 */
class PensopayCancelModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    /**
     * @return void
     */
    public function postProcess()
    {
        $link = $this->context->link;
        $module = $this->module;
        if (!$link instanceof Link || !$module instanceof PaymentModule) {
            Tools::redirect('index.php');

            return;
        }

        $messages = new ReturnMessages($this->context);
        $verified = (new ReturnRequestVerifier())->verify(Tools::getValue('id_cart'), Tools::getValue('key'));
        if ($verified === null || $verified->order === null) {
            $this->errors[] = $messages->cartNotFound();
            $this->redirectWithNotifications($link->getPageLink('cart', true, null, ['action' => 'show']));

            return;
        }

        $action = (new CancelHandler($module, $this->context))->handle($verified, $verified->order);
        if ($action === CancelAction::Confirmation) {
            Tools::redirect($link->getPageLink('order-confirmation', true, null, [
                'id_cart' => (int) $verified->cart->id,
                'id_module' => (int) $module->id,
                'id_order' => (int) $verified->order->id,
                'key' => (string) $verified->order->secure_key,
            ]));

            return;
        }

        $this->errors[] = $action === CancelAction::RestoreFailed ? $messages->paymentFailed() : $messages->paymentCancelled();
        $this->redirectWithNotifications((new CartRestorer($this->context))->checkoutUrl($link));
    }
}
