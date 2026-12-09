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
 * Maps each order reference sent to pensopay to its cart and payment ID.
 */
final class PaymentAttemptRepository
{
    // Without prefix. Duplicated in pensopay.php, which creates the table.
    public const TABLE = 'pensopay_payment';

    /**
     * Called before the API request, so the callback can find the order even if saving the payment ID fails.
     *
     * @throws \RuntimeException
     */
    public function reserve(int $cartId, int $orderId, int $shopId, string $reference): void
    {
        $now = date('Y-m-d H:i:s');
        // Db::insert() does not escape values.
        $inserted = \Db::getInstance()->insert(self::TABLE, [
            'id_cart' => (int) $cartId,
            'id_order' => (int) $orderId,
            'id_shop' => (int) $shopId,
            'reference' => pSQL($reference),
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

    public function findByReference(string $reference): ?PaymentAttempt
    {
        return $this->findOne('`reference` = \'' . pSQL($reference) . '\'');
    }

    // A cart has one order and so one payment; the newest row wins if an earlier run left a stray one.
    public function findLatestByCart(int $cartId): ?PaymentAttempt
    {
        return $this->findOne('`id_cart` = ' . (int) $cartId . ' ORDER BY `id_pensopay_payment` DESC');
    }

    /**
     * @param string $where escaped SQL after WHERE
     */
    private function findOne(string $where): ?PaymentAttempt
    {
        // getRow() adds LIMIT 1.
        $row = \Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE ' . $where, false);

        if (!is_array($row)) {
            return null;
        }

        return new PaymentAttempt(
            (string) $row['reference'],
            (int) $row['id_cart'],
            (int) $row['id_order'],
            (int) $row['id_shop'],
            $row['payment_id'] !== null ? (int) $row['payment_id'] : null,
        );
    }
}
