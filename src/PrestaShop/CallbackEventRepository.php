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

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Service\Callback\CallbackEventLog;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One row per handled callback, keyed by the body hash: claim → handle → markProcessed or markFailed.
 */
final class CallbackEventRepository implements CallbackEventLog
{
    // Without prefix. Installer creates it; pensopay.php drops it on uninstall.
    public const TABLE = 'pensopay_callback_event';

    public const PROCESSING = 'processing';
    public const PROCESSED = 'processed';
    public const FAILED = 'failed';

    // A crash or timeout leaves the row in processing. Well above the order lock's 10 seconds and a normal request.
    private const STALE_AFTER = 300;

    public function claim(Callback $callback): bool
    {
        $eventKey = $callback->bodyHash;
        $db = \Db::getInstance();
        $now = time();
        // Db::insert() does not escape values. INSERT IGNORE turns a duplicate key into 0 affected rows.
        $inserted = $db->insert(self::TABLE, [
            'payment_id' => $callback->resourceId,
            'event' => pSQL($callback->type . '.' . $callback->action),
            'event_key' => pSQL($eventKey),
            'result' => self::PROCESSING,
            'date_received' => date('Y-m-d H:i:s', $now),
        ], false, true, \Db::INSERT_IGNORE);

        if (!$inserted) {
            throw new \RuntimeException('Could not claim pensopay callback event ' . $eventKey);
        }
        if (self::affectedRows($db) > 0) {
            return true;
        }

        // A retry of a failed or stuck event. One conditional UPDATE, so concurrent retries can't both win.
        $stale = date('Y-m-d H:i:s', $now - self::STALE_AFTER);
        $updated = $db->update(
            self::TABLE,
            ['result' => self::PROCESSING, 'date_received' => date('Y-m-d H:i:s', $now)],
            '`event_key` = \'' . pSQL($eventKey) . '\' AND (`result` = \'' . self::FAILED . '\''
                . ' OR (`result` = \'' . self::PROCESSING . '\' AND `date_received` < \'' . $stale . '\'))'
        );

        if (!$updated) {
            throw new \RuntimeException('Could not claim pensopay callback event ' . $eventKey);
        }

        return self::affectedRows($db) > 0;
    }

    public function markProcessed(Callback $callback): void
    {
        $this->updateResult($callback->bodyHash, self::PROCESSED);
    }

    public function markFailed(Callback $callback): void
    {
        $this->updateResult($callback->bodyHash, self::FAILED);
    }

    /**
     * @throws \RuntimeException
     */
    private function updateResult(string $eventKey, string $result): void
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
