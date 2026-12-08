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

use PensoPay\PrestaShop\Service\Checkout\LogoStrip;
use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;
use PensoPay\PrestaShop\Service\Checkout\PaymentRestrictions;
use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Turns the methods PaymentRestrictions allows into checkout options.
 */
final class PaymentOptionsProvider
{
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
        $factory = new CheckoutContextFactory($this->module, $this->context);
        $methods = $this->restrictions->allowedMethods($factory->create($cart), $factory->availableMethods(...));

        return array_map(fn (string $method): PaymentOption => $this->buildOption($method, $link), $methods);
    }

    private function buildOption(string $method, \Link $link): PaymentOption
    {
        $name = (string) $this->module->name;
        $option = (new PaymentOption())
            ->setModuleName($name)
            ->setCallToActionText($this->callToAction($method))
            ->setAction($link->getModuleLink($name, 'payment', ['method' => $method], true));

        // setLogo() takes no alt text; the theme shows the call to action next to it.
        $logo = $this->logoUrl($method);
        if ($logo !== null) {
            $option->setLogo($logo);
        }

        return $option;
    }

    // Not additionalInformation: themes like classic hide that until the option is selected.
    private function logoUrl(string $method): ?string
    {
        $logos = MethodCatalog::logos($method);
        $dir = _PS_MODULE_DIR_ . $this->module->name . '/views/img/methods/';
        $path = count($logos) === 1 ? $dir . array_key_first($logos) : $this->logoStripPath($method, $logos, $dir);
        $url = $path !== null ? \Media::getMediaPath($path) : null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Built once per logo set and module version, in img/tmp/ since the module folder may not be writable.
     *
     * @param array<string, string> $logos
     */
    private function logoStripPath(string $method, array $logos, string $dir): ?string
    {
        $path = _PS_TMP_IMG_DIR_ . 'pensopay_' . $method . '_' . md5($this->module->version . '|' . implode('|', array_keys($logos))) . '.svg';
        if (is_file($path)) {
            return $path;
        }

        try {
            $svgs = array_map(static fn (string $file): string => (string) file_get_contents($dir . $file), array_keys($logos));
            $tmp = $path . '.' . uniqid('', true);
            // Written aside and renamed, so a parallel request never serves a half-written file.
            if (file_put_contents($tmp, LogoStrip::compose($svgs, implode(', ', $logos))) === false || !rename($tmp, $path)) {
                throw new \RuntimeException('Could not write ' . $path);
            }
        } catch (\Throwable $e) {
            ClientFactory::createLogger()->error('Could not build pensopay logo strip', ['method' => $method, 'error' => $e->getMessage()]);

            return null;
        }

        return $path;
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
}
