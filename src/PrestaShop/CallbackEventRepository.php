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
 * One row per callback event: claim → process → updateResult. A failed event can be claimed again.
 */
final class CallbackEventRepository
{
    // Without prefix. Installer creates it; pensopay.php drops it on uninstall.
    public const TABLE = 'pensopay_callback_event';

    public const PROCESSING = 'processing';
    public const FAILED = 'failed';

    /**
     * Claims the event before it is processed, so two deliveries of the same callback can't both run.
     *
     * @param string $eventKey the event ID, or a hash of the callback body
     *
     * @return bool false when the event is being processed or was processed already
     *
     * @throws \RuntimeException
     */
    public function claim(int $paymentId, string $event, string $eventKey): bool
    {
        $db = \Db::getInstance();
        $now = date('Y-m-d H:i:s');
        // Db::insert() does not escape values. INSERT IGNORE turns a duplicate key into 0 affected rows.
        $inserted = $db->insert(self::TABLE, [
            'payment_id' => (int) $paymentId,
            'event' => pSQL($event),
            'event_key' => pSQL($eventKey),
            'result' => self::PROCESSING,
            'date_received' => $now,
        ], false, true, \Db::INSERT_IGNORE);

        if (!$inserted) {
            throw new \RuntimeException('Could not claim pensopay callback event ' . $eventKey);
        }
        if (self::affectedRows($db) > 0) {
            return true;
        }

        // A retry of a failed event. One conditional UPDATE, so concurrent retries can't both win.
        $updated = $db->update(
            self::TABLE,
            ['result' => self::PROCESSING, 'date_received' => $now],
            '`event_key` = \'' . pSQL($eventKey) . '\' AND `result` = \'' . self::FAILED . '\''
        );

        if (!$updated) {
            throw new \RuntimeException('Could not claim pensopay callback event ' . $eventKey);
        }

        return self::affectedRows($db) > 0;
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

    /**
     * Reads the count of the last statement. Impure, so PHPStan doesn't reuse the first read after the UPDATE.
     *
     * @phpstan-impure
     */
    private static function affectedRows(\Db $db): int
    {
        return (int) $db->Affected_Rows();
    }
}
