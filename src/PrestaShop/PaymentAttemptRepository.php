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

    // Two parallel requests may get the same number; the reference stays unique through its random part.
    public function nextAttempt(int $cartId): int
    {
        $max = \Db::getInstance()->getValue(
            'SELECT MAX(`attempt`) FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_cart` = ' . (int) $cartId,
            false
        );

        return (int) $max + 1;
    }

    /**
     * Called before the API request, so a failed request still uses up the attempt.
     *
     * @throws \RuntimeException
     */
    public function reserve(int $cartId, int $shopId, string $reference, int $attempt): void
    {
        $now = date('Y-m-d H:i:s');
        // Db::insert() does not escape values.
        $inserted = \Db::getInstance()->insert(self::TABLE, [
            'id_cart' => (int) $cartId,
            'id_shop' => (int) $shopId,
            'reference' => pSQL($reference),
            'attempt' => (int) $attempt,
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
        $row = \Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `reference` = \'' . pSQL($reference) . '\'',
            false
        );

        if (!is_array($row)) {
            return null;
        }

        return new PaymentAttempt(
            (string) $row['reference'],
            (int) $row['id_cart'],
            (int) $row['id_shop'],
            (int) $row['attempt'],
            $row['payment_id'] !== null ? (int) $row['payment_id'] : null,
        );
    }
}
