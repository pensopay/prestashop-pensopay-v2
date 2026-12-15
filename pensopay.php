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
use PensoPay\PrestaShop\PrestaShop\FrontAssets;
use PensoPay\PrestaShop\PrestaShop\HeldEmailReleaser;
use PensoPay\PrestaShop\PrestaShop\Installer;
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
 * Each hook checks the PHP version before it touches src/.
 */
class Pensopay extends PaymentModule
{
    private const MIN_PHP_VERSION_ID = 80100;
    private const MIN_PHP_VERSION = '8.1';

    /**
     * Deleted on uninstall, which can't load src/ on old PHP. Copies of ClientFactory's keys; ClientFactoryTest checks them.
     * The order state IDs stay, so a reinstall reuses the states.
     */
    private const CONFIG_KEYS = [
        'PENSOPAY_API_KEY',
        'PENSOPAY_ENVIRONMENT',
        'PENSOPAY_API_BASE_URL',
        'PENSOPAY_PRIVATE_KEY',
        'PENSOPAY_LOG_LEVEL',
        'PENSOPAY_ENABLED_METHODS',
        'PENSOPAY_CTA_TEXT',
        'PENSOPAY_MIN_AMOUNT',
        'PENSOPAY_MAX_AMOUNT',
        'PENSOPAY_METHODS_CACHE',
    ];

    // Dropped on uninstall. Installer creates them; the smoke test checks both lists match.
    private const TABLES = ['pensopay_transaction', 'pensopay_callback_event', 'pensopay_held_email'];

    private const HOOKS = [
        'paymentOptions',
        'displayPaymentReturn',
        'actionFrontControllerSetMedia',
        'actionFrontControllerInitAfter',
        'actionEmailSendBefore',
        'actionOrderStatusPostUpdate',
    ];

    public function __construct()
    {
        $this->name = 'pensopay';
        $this->tab = 'payments_gateways';
        $this->version = '0.2.2';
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
            && (new Installer($this))->install()
            && $this->registerHook(self::HOOKS);
    }

    /**
     * Must work on any PHP version, so it never touches src/ or vendor/.
     * parent::uninstall() removes the hook registrations.
     */
    public function uninstall(): bool
    {
        foreach (self::CONFIG_KEYS as $key) {
            Configuration::deleteByName($key);
        }

        $tables = array_map(function (string $table): string {
            return '`' . _DB_PREFIX_ . $table . '`';
        }, self::TABLES);

        // The order states are only hidden: existing orders still use them.
        return Db::getInstance()->execute('DROP TABLE IF EXISTS ' . implode(', ', $tables))
            && Db::getInstance()->update('order_state', ['deleted' => 1], '`module_name` = \'' . pSQL((string) $this->name) . '\'')
            && parent::uninstall();
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return PaymentOption[]
     */
    public function hookPaymentOptions(array $params): array
    {
        $context = $this->supportedContext();
        $link = $context !== null ? $context->link : null;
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
        $context = $this->supportedContext();
        $order = $params['order'] ?? null;
        // Core calls this hook for every payment module, so skip orders paid with others.
        if ($context === null || !$order instanceof Order || $order->module !== $this->name) {
            return '';
        }

        return (new PaymentReturnRenderer($this, $context))->render($order);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookActionFrontControllerSetMedia(array $params): void
    {
        $context = $this->supportedContext();
        $controller = $context !== null ? $context->controller : null;
        if ($controller instanceof FrontController) {
            FrontAssets::register($controller, (string) $this->name);
        }
    }

    /**
     * Runs after core dropped a session cart that already has an order, e.g. after browser back from the payment window.
     *
     * @param array<string, mixed> $params
     */
    public function hookActionFrontControllerInitAfter(array $params): void
    {
        $context = $this->supportedContext();
        $controller = $params['controller'] ?? null;
        if ($context === null || !$controller instanceof FrontController) {
            return;
        }

        $cancelUrl = (new PendingCartRecovery($this, $context))->cancelUrlFor($controller);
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
        $newState = $params['newOrderStatus'] ?? null;
        if (self::isPhpVersionSupported() && $newState instanceof OrderState) {
            (new HeldEmailReleaser((string) $this->name))->onStatusChange((int) ($params['id_order'] ?? 0), $newState);
        }
    }

    /**
     * The context, or null on unsupported PHP.
     * PrestaShop 9.2 types $this->context as nullable, older versions do not. The @var gives PHPStan the same type on every version.
     */
    private function supportedContext(): ?Context
    {
        /** @var Context|null $context */
        $context = $this->context;

        return self::isPhpVersionSupported() && $context instanceof Context ? $context : null;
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
