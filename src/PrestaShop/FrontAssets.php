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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * actionFrontControllerSetMedia: the shop stylesheet, only where the module renders markup.
 */
final class FrontAssets
{
    public static function register(\FrontController $controller, string $moduleName): void
    {
        // The confirmation page and the module's own pages.
        $isOwnPage = $controller instanceof \ModuleFrontController && $controller->module->name === $moduleName;
        if ($controller->php_self !== 'order-confirmation' && !$isOwnPage) {
            return;
        }

        $controller->registerStylesheet(
            'modules-' . $moduleName . '-front',
            'modules/' . $moduleName . '/views/css/front.css',
            ['media' => 'all', 'priority' => 200]
        );
    }
}
