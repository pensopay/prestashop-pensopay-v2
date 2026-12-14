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
 * Emails held back until the order is paid: hold → claimAll (paid) or discard (cancelled), or purged after RETENTION_DAYS.
 * Keyed by order reference, since one pensopay payment covers every order of a split cart.
 */
final class HeldEmailRepository
{
    // Without prefix. Installer creates it; pensopay.php drops it on uninstall.
    public const TABLE = 'pensopay_held_email';

    // Rows of orders nobody pays or cancels, e.g. a closed payment tab. Well past any payment authorization's lifetime.
    private const RETENTION_DAYS = 30;

    /**
     * @param array<string, mixed> $mailArgs the actionEmailSendBefore params, replayed into Mail::Send on release
     *
     * @throws \RuntimeException also when the args can't be encoded, e.g. a binary attachment
     */
    public function hold(string $reference, string $template, array $mailArgs): void
    {
        try {
            $json = json_encode($mailArgs, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException('Could not encode held email ' . $template . ' for ' . $reference, 0, $e);
        }

        $this->purgeExpired();

        // Db::insert() does not escape values. htmlOK, or pSQL strips the email's HTML.
        $inserted = \Db::getInstance()->insert(self::TABLE, [
            'reference' => pSQL($reference),
            'template' => pSQL($template),
            'mail_args' => pSQL($json, true),
            'date_add' => date('Y-m-d H:i:s'),
        ]);

        if (!$inserted) {
            throw new \RuntimeException('Could not hold email ' . $template . ' for ' . $reference);
        }
    }

    /**
     * Takes the held emails for sending. Each row is deleted on its own, and only a delete that removed it returns it,
     * so a concurrent release can't send the same email twice.
     *
     * @return list<array<string, mixed>> the mail args, as given to hold()
     *
     * @throws \PrestaShopDatabaseException
     */
    public function claimAll(string $reference): array
    {
        $db = \Db::getInstance();
        $rows = $db->executeS(
            'SELECT `id_pensopay_held_email`, `mail_args` FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `reference` = \'' . pSQL($reference) . '\'
            ORDER BY `id_pensopay_held_email`'
        );

        $claimed = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $db->delete(self::TABLE, '`id_pensopay_held_email` = ' . (int) $row['id_pensopay_held_email']);
            if (self::affectedRows($db) !== 1) {
                continue;
            }

            $args = json_decode((string) $row['mail_args'], true);
            if (is_array($args)) {
                $claimed[] = $args;
            }
        }

        return $claimed;
    }

    public function discard(string $reference): void
    {
        \Db::getInstance()->delete(self::TABLE, '`reference` = \'' . pSQL($reference) . '\'');
    }

    private function purgeExpired(): void
    {
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . self::RETENTION_DAYS . ' days'));
        \Db::getInstance()->delete(self::TABLE, '`date_add` < \'' . pSQL($cutoff) . '\'');
    }

    /**
     * @phpstan-impure
     */
    private static function affectedRows(\Db $db): int
    {
        return (int) $db->Affected_Rows();
    }
}
