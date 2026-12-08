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
use PensoPay\PrestaShop\PrestaShop\PaymentStarter;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The checkout option's action URL. Creates the payment and redirects to the pensopay payment window.
 * Logic belongs in PaymentStarter.
 */
class PensopayPaymentModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    /**
     * @return void
     */
    public function postProcess()
    {
        $module = $this->module;
        $link = $this->context->link;
        if (!$module instanceof PaymentModule || !$link instanceof Link) {
            Tools::redirect('index.php?controller=order');

            return;
        }

        $result = (new PaymentStarter($module, $this->context))->start((string) Tools::getValue('method'));
        if ($result->paymentUrl !== null) {
            Tools::redirect($result->paymentUrl);

            return;
        }

        $this->errors[] = (string) $result->error;
        $this->redirectWithNotifications($link->getPageLink('order', true, null, ['step' => 3]));
    }
}
