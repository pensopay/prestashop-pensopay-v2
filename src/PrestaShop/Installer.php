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

use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's install work after parent::install(): tables, order states and default settings.
 * Uninstall stays in pensopay.php, since it must run on any PHP version.
 */
final class Installer
{
    public function __construct(
        private readonly \Module $module,
    ) {
    }

    public function install(): bool
    {
        return $this->installTables()
            && $this->installOrderStates()
            && \Configuration::updateValue(ClientFactory::CONFIG_ENVIRONMENT, 'test')
            && \Configuration::updateValue(ClientFactory::CONFIG_LOG_LEVEL, 'error')
            && \Configuration::updateValue(ClientFactory::CONFIG_ENABLED_METHODS, json_encode(MethodCatalog::methods()));
    }

    /**
     * pensopay_transaction: one row per payment attempt. Amounts are in minor units. id_order is NULL until the payment is authorized.
     * pensopay_callback_event: one row per processed callback; the unique event_key makes handling idempotent.
     * pensopay_held_email: emails held back until the order is paid; no unique key, as a split cart holds one per order.
     */
    private function installTables(): bool
    {
        // payment_id is NULL until the payment is created; a UNIQUE key allows several NULLs.
        $tables = [
            TransactionRepository::TABLE => '
                `id_pensopay_transaction` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_order` INT UNSIGNED NULL,
                `id_cart` INT UNSIGNED NOT NULL,
                `id_shop` INT UNSIGNED NOT NULL,
                `payment_id` BIGINT UNSIGNED NULL,
                `reference` VARCHAR(9) NOT NULL,
                `method` VARCHAR(32) NOT NULL DEFAULT \'\',
                `state` VARCHAR(32) NOT NULL DEFAULT \'pending\',
                `amount` INT UNSIGNED NOT NULL DEFAULT 0,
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
                KEY `id_cart` (`id_cart`)',
            CallbackEventRepository::TABLE => '
                `id_pensopay_callback_event` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `payment_id` BIGINT UNSIGNED NOT NULL,
                `event` VARCHAR(64) NOT NULL,
                `event_key` VARCHAR(64) NOT NULL,
                `result` VARCHAR(32) NOT NULL,
                `date_received` DATETIME NOT NULL,
                PRIMARY KEY (`id_pensopay_callback_event`),
                UNIQUE KEY `event_key` (`event_key`),
                KEY `payment_id` (`payment_id`)',
            HeldEmailRepository::TABLE => '
                `id_pensopay_held_email` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `reference` VARCHAR(36) NOT NULL,
                `template` VARCHAR(64) NOT NULL,
                `mail_args` MEDIUMTEXT NOT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_pensopay_held_email`),
                KEY `reference` (`reference`)',
        ];

        $options = ' ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        foreach ($tables as $table => $columns) {
            if (!\Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . $table . '` (' . $columns . ')' . $options)) {
                return false;
            }
        }

        return true;
    }

    private function installOrderStates(): bool
    {
        foreach (OrderStates::DEFINITIONS as $configKey => $definition) {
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
        $moduleName = (string) $this->module->name;

        // Reuse the state from an earlier install, so old and new orders share it and merchant renames survive.
        $existingId = (int) \Db::getInstance()->getValue(
            'SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_state`
            WHERE `id_order_state` = ' . (int) \Configuration::getGlobalValue($configKey) . '
            AND `module_name` = \'' . pSQL($moduleName) . '\'',
            false
        );

        $state = new \OrderState($existingId > 0 ? $existingId : null);
        if ($existingId <= 0) {
            $state->name = [];
            foreach (\Language::getIDs(false) as $languageId) {
                $iso = (string) \Language::getIsoById((int) $languageId);
                $state->name[(int) $languageId] = $definition['names'][$iso] ?? $definition['names']['en'];
            }
            $state->module_name = $moduleName;
            $state->color = $definition['color'];
            // No state email: the order confirmation is held back until the order is paid (EmailInterceptor).
            $state->send_email = false;
            $state->paid = $definition['paid'];
            $state->logable = $definition['paid'];
            // Invoice stays off until the payment is captured.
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
        if (!$state->save() || !\Configuration::updateGlobalValue($configKey, (int) $state->id)) {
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
            copy($this->module->getLocalPath() . 'views/img/os/pensopay.gif', $target);
        }
    }
}
