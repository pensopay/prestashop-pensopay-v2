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
use PensoPay\PrestaShop\PrestaShop\ClientFactory;
use PensoPay\PrestaShop\Service\Callback\CallbackProcessor;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * pensopay's server-to-server callback. CallbackProcessor does the work; this only adapts the request to PrestaShop:
 * no theme, no redirects, no cookies, and it still answers while the shop is in maintenance mode.
 */
class PensopayCallbackModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    /**
     * @return void
     */
    public function init()
    {
        // pensopay keeps no cookies, so a cookie set by init() or another module's hook would only add a session.
        $cookie = $this->context->cookie;
        if ($cookie instanceof Cookie) {
            $cookie->disallowWriting();
        }

        parent::init();
    }

    /**
     * @return void
     */
    public function postProcess()
    {
        try {
            $module = $this->module;
            if (!$module instanceof PaymentModule) {
                throw new RuntimeException('The pensopay module could not be loaded');
            }
            $status = ClientFactory::createCallbackProcessor($module, $this->context)->process(
                (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
                (string) file_get_contents('php://input'),
                isset($_SERVER['HTTP_PENSOPAY_SIGNATURE']) ? (string) $_SERVER['HTTP_PENSOPAY_SIGNATURE'] : null
            );
        } catch (Throwable $e) {
            // E.g. the configuration can't be read. Without this, PrestaShop would render its error page.
            ClientFactory::createLogger()->error('pensopay callback failed before processing', [
                'error' => $e::class,
                'message' => $e->getMessage(),
            ]);
            $status = CallbackProcessor::SERVER_ERROR;
        }

        http_response_code($status);
        if ($status === CallbackProcessor::METHOD_NOT_ALLOWED) {
            header('Allow: POST');
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        exit;
    }

    /**
     * pensopay must reach the endpoint while the shop is closed, or it gets a 503 and the theme.
     *
     * @return void
     */
    protected function displayMaintenancePage()
    {
    }

    /**
     * pensopay's servers may sit in a country the shop blocks by geolocation.
     *
     * @return void
     */
    protected function displayRestrictedCountryPage()
    {
    }

    /**
     * A redirect would drop the POST body.
     *
     * @return void
     */
    protected function sslRedirection()
    {
    }

    /**
     * A redirect would drop the POST body.
     *
     * @param string $canonical_url
     *
     * @return void
     */
    protected function canonicalRedirection($canonical_url = '')
    {
    }
}
