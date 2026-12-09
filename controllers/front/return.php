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
use PensoPay\PrestaShop\PrestaShop\CartRestorer;
use PensoPay\PrestaShop\PrestaShop\ClientFactory;
use PensoPay\PrestaShop\PrestaShop\OrderStatusReader;
use PensoPay\PrestaShop\PrestaShop\ReturnMessages;
use PensoPay\PrestaShop\PrestaShop\ReturnRequestVerifier;
use PensoPay\PrestaShop\PrestaShop\VerifiedReturn;
use PensoPay\PrestaShop\Service\Payment\ReturnAction;
use PensoPay\PrestaShop\Service\Payment\ReturnDecision;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The payment window's success URL. Only reads the order: the callback is what creates the payment record and marks it paid.
 */
class PensopayReturnModuleFrontController extends ModuleFrontController
{
    // 10 polls 3 seconds apart: about 30 seconds before the fallback message.
    private const POLL_INTERVAL_MS = 3000;
    private const POLL_TRIES = 10;

    /** @var bool */
    public $ssl = true;

    /** @var VerifiedReturn|null set when the processing page is shown */
    private $pending;

    /**
     * Runs before postProcess(), so the script is always registered; it does nothing without the processing markup.
     *
     * @return bool
     */
    public function setMedia()
    {
        $result = parent::setMedia();

        $this->registerJavascript(
            'modules-pensopay-processing',
            'modules/' . $this->module->name . '/views/js/processing.js',
            ['position' => 'bottom', 'priority' => 200]
        );

        return $result;
    }

    /**
     * @return void
     */
    public function postProcess()
    {
        $link = $this->context->link;
        if (!$link instanceof Link) {
            Tools::redirect('index.php');

            return;
        }

        $messages = new ReturnMessages($this->context);
        $verified = (new ReturnRequestVerifier())->verify(Tools::getValue('id_cart'), Tools::getValue('key'));
        $action = $verified !== null ? ReturnDecision::decide(OrderStatusReader::of($verified->order)) : ReturnAction::NotFound;

        if ($verified === null || $action === ReturnAction::NotFound) {
            $this->errors[] = $messages->cartNotFound();
            $this->redirectWithNotifications($link->getPageLink('cart', true, null, ['action' => 'show']));

            return;
        }

        if ($action === ReturnAction::Confirmation && $verified->order !== null) {
            Tools::redirect($link->getPageLink('order-confirmation', true, null, [
                'id_cart' => (int) $verified->cart->id,
                'id_module' => (int) $this->module->id,
                'id_order' => (int) $verified->order->id,
                'key' => (string) $verified->order->secure_key,
            ]));

            return;
        }

        if ($action === ReturnAction::Failed) {
            // The order was cancelled, e.g. by the cancel page in another tab: same outcome as a failed payment.
            $restorer = new CartRestorer($this->context);
            try {
                $restorer->restore($verified->cart);
            } catch (RuntimeException|PrestaShopException $e) {
                ClientFactory::createLogger()->error('Could not restore cart after failed pensopay payment', ['cart' => (int) $verified->cart->id, 'message' => $e->getMessage()]);
            }
            $this->errors[] = $messages->paymentFailed();
            $this->redirectWithNotifications($restorer->checkoutUrl($link));

            return;
        }

        $this->pending = $verified;
    }

    /**
     * @return void
     */
    public function initContent()
    {
        parent::initContent();

        $link = $this->context->link;
        $smarty = $this->context->smarty;
        if (!$this->pending instanceof VerifiedReturn || !$link instanceof Link || $smarty === null) {
            return;
        }

        $messages = new ReturnMessages($this->context);
        $smarty->assign([
            'pensopay_status_url' => $link->getModuleLink((string) $this->module->name, 'status', [
                'id_cart' => (int) $this->pending->cart->id,
                'key' => (string) $this->pending->customer->secure_key,
            ], true),
            'pensopay_poll_interval' => self::POLL_INTERVAL_MS,
            'pensopay_poll_tries' => self::POLL_TRIES,
            'pensopay_processing_text' => $messages->processing(),
            'pensopay_timeout_text' => $messages->processingTimeout(),
        ]);
        $this->setTemplate('module:pensopay/views/templates/front/processing.tpl');
    }
}
