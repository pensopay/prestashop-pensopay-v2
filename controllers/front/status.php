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
use PensoPay\PrestaShop\PrestaShop\OrderStatusReader;
use PensoPay\PrestaShop\PrestaShop\ReturnRequestVerifier;
use PensoPay\PrestaShop\PrestaShop\TransactionRepository;
use PensoPay\PrestaShop\Service\Payment\OrderStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Polled by the processing page. Answers only pending, paid or failed: no order details.
 */
class PensopayStatusModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    /**
     * @return void
     */
    public function postProcess()
    {
        $verified = (new ReturnRequestVerifier())->verify(Tools::getValue('id_cart'), Tools::getValue('key'));

        // A failed check also says pending, so the endpoint can't be used to probe carts.
        // Database only, no API call per poll: the callback creates the order, or the return page on reload.
        $status = $verified === null
            ? OrderStatus::Pending
            : OrderStatusReader::of($verified->order, (new TransactionRepository())->findLatestByCart((int) $verified->cart->id));

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        echo json_encode(['status' => $status->pollStatus()]);
        exit;
    }
}
