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
        $status = 'pending';
        if ($verified !== null) {
            $status = match (OrderStatusReader::of($verified->order)) {
                OrderStatus::Paid => 'paid',
                OrderStatus::Failed => 'failed',
                OrderStatus::Pending, OrderStatus::None => 'pending',
            };
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        echo json_encode(['status' => $status]);
        exit;
    }
}
