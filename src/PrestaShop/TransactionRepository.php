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
 * One row per payment attempt: the order reference sent to pensopay, its cart, order, payment ID, state and amounts.
 */
final class TransactionRepository
{
    // Without prefix. Installer creates it; pensopay.php drops it on uninstall.
    public const TABLE = 'pensopay_transaction';

    /**
     * Called before the API request, so the callback can find the order even if saving the payment ID fails.
     *
     * @throws \RuntimeException
     */
    public function reserve(int $cartId, int $orderId, int $shopId, string $reference, string $currency, bool $testMode): void
    {
        $now = date('Y-m-d H:i:s');
        // Db::insert() does not escape values.
        $inserted = \Db::getInstance()->insert(self::TABLE, [
            'id_cart' => (int) $cartId,
            'id_order' => (int) $orderId,
            'id_shop' => (int) $shopId,
            'reference' => pSQL($reference),
            'currency' => pSQL($currency),
            'test_mode' => (int) $testMode,
            'date_add' => $now,
            'date_upd' => $now,
        ]);

        if (!$inserted) {
            throw new \RuntimeException('Could not reserve pensopay payment reference ' . $reference);
        }
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopDatabaseException in debug mode, like insert()
     */
    public function attachPaymentId(string $reference, int $paymentId): void
    {
        $updated = \Db::getInstance()->update(
            self::TABLE,
            ['payment_id' => (int) $paymentId, 'date_upd' => date('Y-m-d H:i:s')],
            '`reference` = \'' . pSQL($reference) . '\''
        );

        if (!$updated) {
            throw new \RuntimeException('Could not save pensopay payment ID for reference ' . $reference);
        }
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopDatabaseException in debug mode, like insert()
     */
    public function updateState(int $paymentId, string $state, int $authorized, int $captured, int $refunded): void
    {
        $updated = \Db::getInstance()->update(
            self::TABLE,
            [
                'state' => pSQL($state),
                'amount_authorized' => (int) $authorized,
                'amount_captured' => (int) $captured,
                'amount_refunded' => (int) $refunded,
                'date_upd' => date('Y-m-d H:i:s'),
            ],
            '`payment_id` = ' . (int) $paymentId
        );

        if (!$updated) {
            throw new \RuntimeException('Could not update pensopay transaction for payment ' . $paymentId);
        }
    }

    public function findByReference(string $reference): ?Transaction
    {
        return $this->findOne('`reference` = \'' . pSQL($reference) . '\'');
    }

    public function findByPaymentId(int $paymentId): ?Transaction
    {
        return $this->findOne('`payment_id` = ' . (int) $paymentId);
    }

    // Each attempt gets its own order, but the newest row wins should a retry ever reuse one.
    public function findByOrderId(int $orderId): ?Transaction
    {
        return $this->findOne('`id_order` = ' . (int) $orderId . ' ORDER BY `id_pensopay_transaction` DESC');
    }

    /**
     * @param string $where escaped SQL after WHERE
     */
    private function findOne(string $where): ?Transaction
    {
        // getRow() adds LIMIT 1.
        $row = \Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE ' . $where, false);

        if (!is_array($row)) {
            return null;
        }

        return new Transaction(
            (string) $row['reference'],
            (int) $row['id_cart'],
            (int) $row['id_order'],
            (int) $row['id_shop'],
            $row['payment_id'] !== null ? (int) $row['payment_id'] : null,
            (string) $row['state'],
            (int) $row['amount_authorized'],
            (int) $row['amount_captured'],
            (int) $row['amount_refunded'],
            (string) $row['currency'],
            (bool) $row['test_mode'],
        );
    }
}
