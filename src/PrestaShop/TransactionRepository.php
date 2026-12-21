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

use PensoPay\PrestaShop\Api\Dto\Payment;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One row per payment attempt: the reference sent to pensopay, its cart, payment ID, state and amounts,
 * and the order once the payment is authorized.
 */
final class TransactionRepository
{
    // Without prefix. Installer creates it; pensopay.php drops it on uninstall.
    public const TABLE = 'pensopay_transaction';

    /**
     * Called before the API request, so the callback can find the cart even if saving the payment ID fails.
     *
     * @param int $amount sent to pensopay, in minor units
     *
     * @return int the row's ID
     *
     * @throws \RuntimeException
     */
    public function reserve(int $cartId, int $shopId, string $reference, string $currency, bool $testMode, string $method, int $amount): int
    {
        $db = \Db::getInstance();
        $now = date('Y-m-d H:i:s');
        // Db::insert() does not escape values.
        $inserted = $db->insert(self::TABLE, [
            'id_cart' => (int) $cartId,
            'id_shop' => (int) $shopId,
            'reference' => pSQL($reference),
            'currency' => pSQL($currency),
            'test_mode' => (int) $testMode,
            'method' => pSQL($method),
            'amount' => (int) $amount,
            'date_add' => $now,
            'date_upd' => $now,
        ]);

        if (!$inserted) {
            throw new \RuntimeException('Could not reserve pensopay payment reference ' . $reference);
        }

        return (int) $db->Insert_ID();
    }

    /**
     * @throws \RuntimeException
     * @throws \PrestaShopDatabaseException in debug mode, like insert()
     */
    public function attachOrder(int $transactionId, int $orderId): void
    {
        $updated = \Db::getInstance()->update(
            self::TABLE,
            ['id_order' => (int) $orderId, 'date_upd' => date('Y-m-d H:i:s')],
            '`id_pensopay_transaction` = ' . (int) $transactionId
        );

        if (!$updated) {
            throw new \RuntimeException('Could not save order ' . $orderId . ' on pensopay transaction ' . $transactionId);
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
     * Saves the payment's state and amounts as pensopay reported them. Skipped when the payment is older than what is
     * saved, i.e. it has less captured or refunded: callbacks can arrive out of order, and amounts only ever grow.
     *
     * @throws \RuntimeException
     * @throws \PrestaShopDatabaseException in debug mode, like insert()
     */
    public function recordState(Payment $payment): void
    {
        $updated = \Db::getInstance()->update(
            self::TABLE,
            [
                'state' => pSQL($payment->stateRaw),
                'amount_authorized' => $payment->state?->isPaid() === true ? $payment->amount : 0,
                'amount_captured' => $payment->captured,
                'amount_refunded' => $payment->refunded,
                'date_upd' => date('Y-m-d H:i:s'),
            ],
            '`payment_id` = ' . (int) $payment->id
            . ' AND `amount_captured` <= ' . (int) $payment->captured
            . ' AND `amount_refunded` <= ' . (int) $payment->refunded
        );

        if (!$updated) {
            throw new \RuntimeException('Could not update pensopay transaction for payment ' . $payment->id);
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

    public function findByOrderId(int $orderId): ?Transaction
    {
        return $this->findOne('`id_order` = ' . (int) $orderId . ' ORDER BY `id_pensopay_transaction` DESC');
    }

    // A cart gets a new row for each payment attempt; the return and cancel pages care about the last one.
    public function findLatestByCart(int $cartId): ?Transaction
    {
        return $this->findOne('`id_cart` = ' . (int) $cartId . ' ORDER BY `id_pensopay_transaction` DESC');
    }

    public function referenceExists(string $reference): bool
    {
        return $this->findByReference($reference) !== null;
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
            (int) $row['id_pensopay_transaction'],
            (string) $row['reference'],
            (int) $row['id_cart'],
            $row['id_order'] !== null ? (int) $row['id_order'] : null,
            (int) $row['id_shop'],
            $row['payment_id'] !== null ? (int) $row['payment_id'] : null,
            (string) $row['method'],
            (string) $row['state'],
            (int) $row['amount'],
            (int) $row['amount_authorized'],
            (int) $row['amount_captured'],
            (int) $row['amount_refunded'],
            (string) $row['currency'],
            (bool) $row['test_mode'],
        );
    }
}
