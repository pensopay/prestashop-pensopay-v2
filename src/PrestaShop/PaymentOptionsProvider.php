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

use PensoPay\PrestaShop\Api\Dto\PaymentMethods;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Service\Checkout\CheckoutContext;
use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;
use PensoPay\PrestaShop\Service\Checkout\PaymentRestrictions;
use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Reads the shop and cart for PaymentRestrictions and turns the allowed methods into checkout options.
 */
final class PaymentOptionsProvider
{
    private const TEMPLATE = 'views/templates/hook/payment_option.tpl';

    public function __construct(
        private readonly \PaymentModule $module,
        private readonly \Context $context,
        private readonly PaymentRestrictions $restrictions = new PaymentRestrictions(),
    ) {
    }

    /**
     * @return PaymentOption[]
     */
    public function getOptions(\Cart $cart, \Link $link): array
    {
        $methods = $this->restrictions->allowedMethods($this->buildContext($cart), $this->availableMethods(...));

        return array_map(fn (string $method): PaymentOption => $this->buildOption($method, $link), $methods);
    }

    private function buildContext(\Cart $cart): CheckoutContext
    {
        [$currencyAllowed, $countryAllowed, $carrierAllowed] = $this->shopRestrictions($cart);

        return new CheckoutContext(
            moduleActive: (bool) $this->module->active,
            hasApiKey: trim((string) \Configuration::get(ClientFactory::CONFIG_API_KEY)) !== '',
            currencyAllowed: $currencyAllowed,
            countryAllowed: $countryAllowed,
            carrierAllowed: $carrierAllowed,
            cartTotal: $this->cartTotalInDefaultCurrency($cart),
            minAmount: self::amount(\Configuration::get(ClientFactory::CONFIG_MIN_AMOUNT)),
            maxAmount: self::amount(\Configuration::get(ClientFactory::CONFIG_MAX_AMOUNT)),
            enabledMethods: self::enabledMethods(),
        );
    }

    /**
     * Payment > Preferences: the same tables core's Hook::exec filters paymentOptions on, checked again
     * for OPC modules that call the hook differently. Like core, no country or carrier chosen yet means no restriction.
     *
     * @return array{bool, bool, bool} currency, country, carrier allowed
     */
    private function shopRestrictions(\Cart $cart): array
    {
        $country = $this->context->country;
        $countryId = $country instanceof \Country && \Validate::isLoadedObject($country) ? (int) $country->id : 0;
        $carrier = new \Carrier((int) $cart->id_carrier);
        $carrierReference = \Validate::isLoadedObject($carrier) ? (int) $carrier->id_reference : 0;

        $where = '`id_module` = ' . (int) $this->module->id . ' AND `id_shop` = ' . (int) $cart->id_shop;
        $row = \Db::getInstance()->getRow(
            'SELECT
                EXISTS(SELECT 1 FROM `' . _DB_PREFIX_ . 'module_currency` WHERE ' . $where . ' AND `id_currency` = ' . (int) $cart->id_currency . ') AS currency_allowed,
                EXISTS(SELECT 1 FROM `' . _DB_PREFIX_ . 'module_country` WHERE ' . $where . ' AND `id_country` = ' . $countryId . ') AS country_allowed,
                EXISTS(SELECT 1 FROM `' . _DB_PREFIX_ . 'module_carrier` WHERE ' . $where . ' AND `id_reference` = ' . $carrierReference . ') AS carrier_allowed',
            false
        );
        $row = is_array($row) ? $row : [];

        return [
            !empty($row['currency_allowed']),
            $countryId === 0 || !empty($row['country_allowed']),
            $carrierReference === 0 || !empty($row['carrier_allowed']),
        ];
    }

    // The min/max settings are in the shop's default currency.
    private function cartTotalInDefaultCurrency(\Cart $cart): float
    {
        $total = (float) $cart->getOrderTotal(true, \Cart::BOTH);

        return (float) \Tools::convertPrice($total, new \Currency((int) $cart->id_currency), false);
    }

    private function availableMethods(): PaymentMethods
    {
        try {
            return ClientFactory::createMethodsCache((string) $this->module->version)->get();
        } catch (PensopayException $e) {
            // Only the client and its config can throw here, e.g. a malformed API key.
            ClientFactory::createLogger()->error('Could not load pensopay payment methods', ['error' => $e->getMessage()]);

            return PaymentMethods::fromArray(['methods' => []]);
        }
    }

    private function buildOption(string $method, \Link $link): PaymentOption
    {
        $name = (string) $this->module->name;
        $option = (new PaymentOption())
            ->setModuleName($name)
            ->setCallToActionText($this->callToAction($method))
            ->setAction($link->getModuleLink($name, 'payment', ['method' => $method], true));

        $logos = $this->logos($method);
        if (count($logos) === 1) {
            // setLogo() takes no alt text; the theme shows the call to action next to it.
            $option->setLogo($logos[0]['url']);
        } elseif ($logos !== [] && $this->context->smarty instanceof \Smarty) {
            // PaymentOption takes one logo, so several (card brands) are shown as a row in the option's details.
            $this->context->smarty->assign('pensopay_logos', $logos);
            $option->setAdditionalInformation($this->module->fetch('module:' . $name . '/' . self::TEMPLATE));
        }

        return $option;
    }

    /**
     * @return list<array{url: string, alt: string}>
     */
    private function logos(string $method): array
    {
        $dir = _PS_MODULE_DIR_ . $this->module->name . '/views/img/methods/';
        $logos = [];
        foreach (MethodCatalog::logos($method) as $file => $brand) {
            $url = \Media::getMediaPath($dir . $file);
            if (is_string($url) && $url !== '') {
                $logos[] = ['url' => $url, 'alt' => $brand];
            }
        }

        return $logos;
    }

    // PENSOPAY_CTA_TEXT is per language: a JSON map of method => text. Empty falls back to the translated default.
    private function callToAction(string $method): string
    {
        $language = $this->context->language;
        $languageId = $language instanceof \Language ? (int) $language->id : null;
        $custom = json_decode((string) \Configuration::get(ClientFactory::CONFIG_CTA_TEXT, $languageId), true);
        if (is_array($custom) && is_string($custom[$method] ?? null) && trim($custom[$method]) !== '') {
            return trim($custom[$method]);
        }

        // Module::trans() is protected. Literal strings so the translation extractor finds them; MethodCatalogTest keeps them in sync.
        $translator = $this->context->getTranslator();

        return match ($method) {
            'card' => $translator->trans('Pay by card', [], 'Modules.Pensopay.Shop'),
            'mobilepay' => $translator->trans('Pay with MobilePay', [], 'Modules.Pensopay.Shop'),
            'anyday' => $translator->trans('Pay with Anyday', [], 'Modules.Pensopay.Shop'),
            default => MethodCatalog::defaultCta($method),
        };
    }

    private static function amount(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @return list<string>
     */
    private static function enabledMethods(): array
    {
        $methods = json_decode((string) \Configuration::get(ClientFactory::CONFIG_ENABLED_METHODS), true);

        return is_array($methods) ? array_values(array_filter($methods, 'is_string')) : [];
    }
}
