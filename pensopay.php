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
use PensoPay\PrestaShop\PrestaShop\EmailInterceptor;
use PensoPay\PrestaShop\PrestaShop\HeldEmailReleaser;
use PensoPay\PrestaShop\PrestaShop\PaymentOptionsProvider;
use PensoPay\PrestaShop\PrestaShop\PaymentReturnRenderer;
use PensoPay\PrestaShop\PrestaShop\PendingCartRecovery;
use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

if (!defined('_PS_VERSION_')) {
    exit;
}

// The Composer autoloader is loaded only on PHP 8.1+. PrestaShop core also includes
// it for active modules on any PHP, so platform-check is off in composer.json.
if (PHP_VERSION_ID >= 80100 && file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

/**
 * Keep this file parseable on PHP 7.2 — modern code belongs in src/.
 *
 * PrestaShop 8.x runs on PHP 7.2+ and includes this file to build the module
 * list, so a parse error here would break the back office before the PHP
 * version check below could run. `php -l` on PHP 7.2 checks this in CI.
 */
class Pensopay extends PaymentModule
{
    private const MIN_PHP_VERSION_ID = 80100;
    private const MIN_PHP_VERSION = '8.1';

    private const CONFIG_API_KEY = 'PENSOPAY_API_KEY';
    private const CONFIG_ENVIRONMENT = 'PENSOPAY_ENVIRONMENT';
    // Internal override (staging). Not shown in the settings form.
    private const CONFIG_API_BASE_URL = 'PENSOPAY_API_BASE_URL';
    private const CONFIG_PRIVATE_KEY = 'PENSOPAY_PRIVATE_KEY';
    private const CONFIG_LOG_LEVEL = 'PENSOPAY_LOG_LEVEL';
    private const CONFIG_ENABLED_METHODS = 'PENSOPAY_ENABLED_METHODS';
    private const CONFIG_CTA_TEXT = 'PENSOPAY_CTA_TEXT';
    private const CONFIG_MIN_AMOUNT = 'PENSOPAY_MIN_AMOUNT';
    private const CONFIG_MAX_AMOUNT = 'PENSOPAY_MAX_AMOUNT';
    private const CONFIG_METHODS_CACHE = 'PENSOPAY_METHODS_CACHE';
    /**
     * The module's order states, keyed by the configuration key that holds each state's ID.
     * Keys duplicated in OrderStates; OrderStatesTest keeps them in sync.
     * Literal names, since the module's translations may not be loaded yet during install.
     * logable counts the order in statistics; invoice stays off until the payment is captured.
     */
    private const ORDER_STATES = [
        'PENSOPAY_OS_PENDING' => [
            'names' => ['en' => 'Awaiting pensopay payment', 'da' => 'Afventer pensopay-betaling'],
            'color' => '#4169E1',
            'paid' => false,
        ],
        'PENSOPAY_OS_AUTHORIZED' => [
            'names' => ['en' => 'Payment authorized', 'da' => 'Betaling autoriseret'],
            'color' => '#32CD32',
            'paid' => true,
        ],
        // The callback did not match the order (amount, currency or test mode).
        'PENSOPAY_OS_REVIEW' => [
            'names' => ['en' => 'Payment review needed', 'da' => 'Betaling skal kontrolleres'],
            'color' => '#FF8C00',
            'paid' => false,
        ],
    ];

    // Without prefix. Duplicated in the repositories; their tests keep them in sync.
    private const TABLE_TRANSACTION = 'pensopay_transaction';
    private const TABLE_CALLBACK_EVENT = 'pensopay_callback_event';
    private const TABLE_HELD_EMAIL = 'pensopay_held_email';

    // Literal copy of MethodCatalog's methods, since src/ can't be loaded here on old PHP. MethodCatalogTest checks it.
    private const DEFAULT_ENABLED_METHODS = ['card', 'mobilepay', 'anyday'];

    /**
     * Hooks registered on install.
     */
    private const HOOKS = [
        'paymentOptions',
        'displayPaymentReturn',
        'displayAdminOrderMain',
        'actionOrderStatusUpdate',
        'actionFrontControllerSetMedia',
        'actionFrontControllerInitAfter',
        'actionEmailSendBefore',
        'actionOrderStatusPostUpdate',
    ];

    public function __construct()
    {
        $this->name = 'pensopay';
        $this->tab = 'payments_gateways';
        $this->version = '0.2.0';
        $this->author = 'Pensopay A/S';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.1.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;
        // Shows currency checkboxes in Payment > Preferences; core then filters paymentOptions by them.
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = $this->trans('Pensopay Payments', [], 'Modules.Pensopay.Admin');
        $this->description = $this->trans('Accept online payments with Pensopay.', [], 'Modules.Pensopay.Admin');

        // $this->id is set only when the module is installed. Warn in the module list instead of failing.
        if (!self::isPhpVersionSupported() && $this->id) {
            $this->warning = $this->getPhpVersionError();
        }
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    public function install(): bool
    {
        // Checked before parent::install() so nothing is written to the database.
        if (!self::isPhpVersionSupported()) {
            $this->_errors[] = $this->getPhpVersionError();

            return false;
        }

        return parent::install()
            && $this->installTables()
            && $this->installOrderStates()
            && $this->registerHook(self::HOOKS)
            && Configuration::updateValue(self::CONFIG_ENVIRONMENT, 'test')
            && Configuration::updateValue(self::CONFIG_LOG_LEVEL, 'error')
            && Configuration::updateValue(self::CONFIG_ENABLED_METHODS, json_encode(self::DEFAULT_ENABLED_METHODS));
    }

    /**
     * Must work on any PHP version, so it never touches src/ or vendor/.
     * parent::uninstall() removes the hook registrations.
     */
    public function uninstall(): bool
    {
        foreach (self::getConfigurationKeys() as $key) {
            Configuration::deleteByName($key);
        }

        // The order states are only hidden: existing orders still use them. Their IDs stay in Configuration for a reinstall.
        return Db::getInstance()->execute(
            'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE_TRANSACTION . '`, `' . _DB_PREFIX_ . self::TABLE_CALLBACK_EVENT . '`, `'
            . _DB_PREFIX_ . self::TABLE_HELD_EMAIL . '`'
        )
            && Db::getInstance()->update('order_state', ['deleted' => 1], '`module_name` = \'' . pSQL((string) $this->name) . '\'')
            && parent::uninstall();
    }

    private function installOrderStates(): bool
    {
        foreach (self::ORDER_STATES as $configKey => $definition) {
            if (!$this->installOrderState($configKey, $definition)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{names: array<string, string>, color: string, paid: bool} $definition
     */
    private function installOrderState(string $configKey, array $definition): bool
    {
        // Reuse the state from an earlier install, so old and new orders share it and merchant renames survive.
        $existingId = (int) Db::getInstance()->getValue(
            'SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_state`
            WHERE `id_order_state` = ' . (int) Configuration::getGlobalValue($configKey) . '
            AND `module_name` = \'' . pSQL((string) $this->name) . '\'',
            false
        );

        $state = new OrderState($existingId > 0 ? $existingId : null);
        if ($existingId <= 0) {
            $state->name = [];
            foreach (Language::getIDs(false) as $languageId) {
                $iso = (string) Language::getIsoById((int) $languageId);
                $state->name[(int) $languageId] = $definition['names'][$iso] ?? $definition['names']['en'];
            }
            $state->module_name = $this->name;
            $state->color = $definition['color'];
            // No state email: the order confirmation is held back until the order is paid (EmailInterceptor).
            $state->send_email = false;
            $state->paid = $definition['paid'];
            $state->logable = $definition['paid'];
            $state->invoice = false;
            $state->shipped = false;
            $state->delivery = false;
            $state->hidden = false;
            $state->unremovable = true;
            $state->pdf_invoice = false;
            $state->pdf_delivery = false;
        }
        $state->deleted = false;

        // Order states are global, so the ID is too.
        if (!$state->save() || !Configuration::updateGlobalValue($configKey, (int) $state->id)) {
            return false;
        }
        $this->installOrderStateIcon((int) $state->id);

        return true;
    }

    // The back office shows img/os/<id>.gif next to the state. A missing icon is cosmetic, so it never fails the install.
    private function installOrderStateIcon(int $stateId): void
    {
        $target = _PS_ORDER_STATE_IMG_DIR_ . $stateId . '.gif';
        if (!file_exists($target) && is_writable(_PS_ORDER_STATE_IMG_DIR_)) {
            copy(__DIR__ . '/views/img/os/pensopay.gif', $target);
        }
    }

    /**
     * pensopay_transaction: one row per payment attempt. Amounts are in minor units.
     * pensopay_callback_event: one row per processed callback; the unique event_key makes handling idempotent.
     * pensopay_held_email: emails held back until the order is paid; no unique key, as a split cart holds one per order.
     */
    private function installTables(): bool
    {
        $options = ' ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // payment_id is NULL until the payment is created; a UNIQUE key allows several NULLs.
        return Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE_TRANSACTION . '` (
                `id_pensopay_transaction` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_order` INT UNSIGNED NOT NULL,
                `id_cart` INT UNSIGNED NOT NULL,
                `id_shop` INT UNSIGNED NOT NULL,
                `payment_id` BIGINT UNSIGNED NULL,
                `reference` VARCHAR(36) NOT NULL,
                `state` VARCHAR(32) NOT NULL DEFAULT \'pending\',
                `amount_authorized` INT UNSIGNED NOT NULL DEFAULT 0,
                `amount_captured` INT UNSIGNED NOT NULL DEFAULT 0,
                `amount_refunded` INT UNSIGNED NOT NULL DEFAULT 0,
                `currency` CHAR(3) NOT NULL DEFAULT \'\',
                `test_mode` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                `date_add` DATETIME NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_pensopay_transaction`),
                UNIQUE KEY `payment_id` (`payment_id`),
                UNIQUE KEY `reference` (`reference`),
                KEY `id_order` (`id_order`),
                KEY `id_cart` (`id_cart`)
            )' . $options
        ) && Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE_CALLBACK_EVENT . '` (
                `id_pensopay_callback_event` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `payment_id` BIGINT UNSIGNED NOT NULL,
                `event` VARCHAR(64) NOT NULL,
                `event_key` VARCHAR(64) NOT NULL,
                `result` VARCHAR(32) NOT NULL,
                `date_received` DATETIME NOT NULL,
                PRIMARY KEY (`id_pensopay_callback_event`),
                UNIQUE KEY `event_key` (`event_key`),
                KEY `payment_id` (`payment_id`)
            )' . $options
        ) && Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE_HELD_EMAIL . '` (
                `id_pensopay_held_email` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `reference` VARCHAR(36) NOT NULL,
                `template` VARCHAR(64) NOT NULL,
                `mail_args` MEDIUMTEXT NOT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_pensopay_held_email`),
                KEY `reference` (`reference`)
            )' . $options
        );
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return PaymentOption[]
     */
    public function hookPaymentOptions(array $params): array
    {
        if (!self::isPhpVersionSupported()) {
            return [];
        }

        // PrestaShop 9.2 types $this->context as nullable, older versions do not.
        // The @var gives PHPStan the same type on every version.
        /** @var Context|null $context */
        $context = $this->context;
        $link = $context instanceof Context ? $context->link : null;
        $cart = $params['cart'] ?? null;
        if ($link === null || !$cart instanceof Cart) {
            return [];
        }

        return (new PaymentOptionsProvider($this, $context))->getOptions($cart, $link);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookDisplayPaymentReturn(array $params): string
    {
        if (!self::isPhpVersionSupported()) {
            return '';
        }

        /** @var Context|null $context */
        $context = $this->context;
        $order = $params['order'] ?? null;
        // Core calls this hook for every payment module, so skip orders paid with others.
        if (!$context instanceof Context || !$order instanceof Order || $order->module !== $this->name) {
            return '';
        }

        return (new PaymentReturnRenderer($this, $context))->render($order);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookDisplayAdminOrderMain(array $params): string
    {
        if (!self::isPhpVersionSupported()) {
            return '';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookActionOrderStatusUpdate(array $params): void
    {
        if (!self::isPhpVersionSupported()) {
            return;
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookActionFrontControllerSetMedia(array $params): void
    {
        if (!self::isPhpVersionSupported()) {
            return;
        }

        /** @var Context|null $context */
        $context = $this->context;
        $controller = $context instanceof Context ? $context->controller : null;
        if (!$controller instanceof FrontController) {
            return;
        }

        // Only where the module renders markup: the confirmation page and its own pages.
        $isOwnPage = $controller instanceof ModuleFrontController && $controller->module->name === $this->name;
        if ($controller->php_self !== 'order-confirmation' && !$isOwnPage) {
            return;
        }

        $controller->registerStylesheet(
            'modules-pensopay-front',
            'modules/' . $this->name . '/views/css/front.css',
            ['media' => 'all', 'priority' => 200]
        );
    }

    /**
     * Runs after core dropped a session cart that already has an order, e.g. after browser back from the payment window.
     *
     * @param array<string, mixed> $params
     */
    public function hookActionFrontControllerInitAfter(array $params): void
    {
        if (!self::isPhpVersionSupported()) {
            return;
        }

        /** @var Context|null $context */
        $context = $this->context;
        $controller = $params['controller'] ?? null;
        // Not AJAX, e.g. add to cart: it would get the cancel page's redirect instead of its JSON.
        if (!$context instanceof Context || !$controller instanceof FrontController || $controller->ajax || Tools::getIsset('ajax')) {
            return;
        }

        // The payment page too: a checkout page restored from the browser cache posts there with the dropped cart.
        $isPaymentPage = $controller instanceof ModuleFrontController
            && $controller->module->name === $this->name
            && Dispatcher::getInstance()->getController() === 'payment';
        if (!$isPaymentPage && !in_array($controller->php_self, ['cart', 'order'], true)) {
            return;
        }

        $cancelUrl = (new PendingCartRecovery($this, $context))->cancelUrl();
        if ($cancelUrl !== null) {
            Tools::redirect($cancelUrl);
        }
    }

    /**
     * Holds back confirmation emails until the order is paid. Returning false stops Mail::Send.
     *
     * @param array<string, mixed> $params
     */
    public function hookActionEmailSendBefore(array $params): bool
    {
        if (!self::isPhpVersionSupported()) {
            return true;
        }

        return (new EmailInterceptor((string) $this->name))->intercept($params);
    }

    /**
     * Sends the held-back emails once the order is paid.
     *
     * @param array<string, mixed> $params
     */
    public function hookActionOrderStatusPostUpdate(array $params): void
    {
        if (!self::isPhpVersionSupported()) {
            return;
        }

        $newState = $params['newOrderStatus'] ?? null;
        if ($newState instanceof OrderState) {
            (new HeldEmailReleaser((string) $this->name))->release((int) ($params['id_order'] ?? 0), $newState);
        }
    }

    /**
     * Configuration keys owned by the module; deleted on uninstall.
     *
     * @return string[]
     */
    private static function getConfigurationKeys(): array
    {
        return [
            self::CONFIG_API_KEY,
            self::CONFIG_ENVIRONMENT,
            self::CONFIG_API_BASE_URL,
            self::CONFIG_PRIVATE_KEY,
            self::CONFIG_LOG_LEVEL,
            self::CONFIG_ENABLED_METHODS,
            self::CONFIG_CTA_TEXT,
            self::CONFIG_MIN_AMOUNT,
            self::CONFIG_MAX_AMOUNT,
            self::CONFIG_METHODS_CACHE,
        ];
    }

    private static function isPhpVersionSupported(): bool
    {
        return PHP_VERSION_ID >= self::MIN_PHP_VERSION_ID;
    }

    private function getPhpVersionError(): string
    {
        return $this->trans(
            'This module requires PHP %required% or higher. Your server runs PHP %current%.',
            [
                '%required%' => self::MIN_PHP_VERSION,
                '%current%' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            ],
            'Modules.Pensopay.Admin'
        );
    }
}
