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
use PensoPay\PrestaShop\PrestaShop\CheckoutLink;
use PensoPay\PrestaShop\PrestaShop\ClientFactory;
use PensoPay\PrestaShop\PrestaShop\LatePaymentResolver;
use PensoPay\PrestaShop\PrestaShop\OrderStatusReader;
use PensoPay\PrestaShop\PrestaShop\PaymentOrderCreator;
use PensoPay\PrestaShop\PrestaShop\ReturnMessages;
use PensoPay\PrestaShop\PrestaShop\ReturnRequestVerifier;
use PensoPay\PrestaShop\PrestaShop\TransactionRepository;
use PensoPay\PrestaShop\PrestaShop\VerifiedReturn;
use PensoPay\PrestaShop\Service\Payment\ReturnAction;
use PensoPay\PrestaShop\Service\Payment\ReturnDecision;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The payment window's success URL. Shows the confirmation once the order exists. The callback normally creates it;
 * when the callback is late, this page asks pensopay and creates it the same way.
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
        $verifier = new ReturnRequestVerifier();
        $verified = $verifier->verify(Tools::getValue('id_cart'), Tools::getValue('key'));

        $module = $this->module;
        if ($verified !== null && $verified->order === null && $module instanceof PaymentModule) {
            // The callback may be late or blocked: ask pensopay, so a paid customer isn't left waiting. Then read the order again.
            $logger = ClientFactory::createLogger();
            (new LatePaymentResolver($module, new PaymentOrderCreator($module, $this->context, $logger), $logger))->resolve($verified->cart);
            $verified = $verifier->verify(Tools::getValue('id_cart'), Tools::getValue('key'));
        }

        $action = ReturnAction::NotFound;
        if ($verified !== null) {
            $transaction = (new TransactionRepository())->findLatestByCart((int) $verified->cart->id);
            $action = ReturnDecision::decide(OrderStatusReader::of($verified->order, $transaction));
        }

        if ($verified === null || $action === ReturnAction::NotFound) {
            $this->errors[] = $messages->cartNotFound();
            $this->redirectWithNotifications($link->getPageLink('cart', true, null, ['action' => 'show']));

            return;
        }

        $confirmationUrl = $verified->confirmationUrl($link, (int) $this->module->id);
        if ($action === ReturnAction::Confirmation && $confirmationUrl !== null) {
            Tools::redirect($confirmationUrl);

            return;
        }

        if ($action === ReturnAction::Failed) {
            // E.g. a rejected card, or the cancel page in another tab. No order was made, so the cart is still in the session.
            $this->errors[] = $messages->paymentFailed();
            $this->redirectWithNotifications(CheckoutLink::url($this->context, $link));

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
