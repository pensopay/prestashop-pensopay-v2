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
 * One row per processed callback. The unique event_key makes callback handling idempotent.
 */
final class CallbackEventRepository
{
    // Without prefix. Duplicated in pensopay.php, which creates the table.
    public const TABLE = 'pensopay_callback_event';

    /**
     * Claims the event before it is processed, so two deliveries of the same callback can't both run.
     *
     * @param string $eventKey the event ID, or a hash of the callback body
     *
     * @return bool false when the event was already recorded
     *
     * @throws \RuntimeException
     */
    public function record(int $paymentId, string $event, string $eventKey, string $result): bool
    {
        $db = \Db::getInstance();
        // Db::insert() does not escape values. INSERT IGNORE turns a duplicate key into 0 affected rows.
        $inserted = $db->insert(self::TABLE, [
            'payment_id' => (int) $paymentId,
            'event' => pSQL($event),
            'event_key' => pSQL($eventKey),
            'result' => pSQL($result),
            'date_received' => date('Y-m-d H:i:s'),
        ], false, true, \Db::INSERT_IGNORE);

        if (!$inserted) {
            throw new \RuntimeException('Could not record pensopay callback event ' . $eventKey);
        }

        return $db->Affected_Rows() > 0;
    }

    /**
     * @throws \RuntimeException
     */
    public function updateResult(string $eventKey, string $result): void
    {
        $updated = \Db::getInstance()->update(
            self::TABLE,
            ['result' => pSQL($result)],
            '`event_key` = \'' . pSQL($eventKey) . '\''
        );

        if (!$updated) {
            throw new \RuntimeException('Could not update pensopay callback event ' . $eventKey);
        }
    }
}
