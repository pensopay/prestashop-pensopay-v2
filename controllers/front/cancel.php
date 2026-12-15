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
use PensoPay\PrestaShop\PrestaShop\CheckoutLink;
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
        if ($verified === null) {
            $this->errors[] = $messages->cartNotFound();
            $this->redirectWithNotifications($link->getPageLink('cart', true, null, ['action' => 'show']));

            return;
        }

        $action = (new CancelHandler($module))->handle($verified);
        if ($action === CancelAction::Confirmation) {
            // Paid after all. The return page shows the confirmation, or creates the order first if the callback hasn't.
            Tools::redirect($link->getModuleLink((string) $module->name, 'return', [
                'id_cart' => (int) $verified->cart->id,
                'key' => (string) $verified->customer->secure_key,
            ], true));

            return;
        }

        $this->errors[] = $action === CancelAction::Failed ? $messages->paymentFailed() : $messages->paymentCancelled();
        $this->redirectWithNotifications(CheckoutLink::url($this->context, $link));
    }
}
