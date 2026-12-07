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

namespace PensoPay\PrestaShop\Api\Log;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One JSON line per entry in <dir>/pensopay-YYYY-MM-DD.log. Daily files let support find and read a day's log.
 * The directory must not be web-accessible.
 */
final class FileLogger implements ApiLogger
{
    public const FILE_PREFIX = 'pensopay-';

    public function __construct(
        private readonly string $directory,
        private readonly LogLevel $level,
    ) {
    }

    public function error(string $message, array $context = []): void
    {
        $this->write(LogLevel::Error, $message, $context);
    }

    public function debug(string $message, array $context = []): void
    {
        if ($this->isDebug()) {
            $this->write(LogLevel::Debug, $message, $context);
        }
    }

    public function isDebug(): bool
    {
        return $this->level === LogLevel::Debug;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function write(LogLevel $level, string $message, array $context): void
    {
        // A logging failure must never break a checkout or a callback.
        set_error_handler(static fn (): bool => true);

        try {
            if (!is_dir($this->directory) || !is_writable($this->directory)) {
                return;
            }

            // JSON escapes newlines, so API text can't forge extra log lines.
            $line = json_encode(
                ['time' => date('c'), 'level' => $level->value, 'message' => $message, 'context' => $context],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
            );

            $file = sprintf('%s/%s%s.log', rtrim($this->directory, '/'), self::FILE_PREFIX, date('Y-m-d'));
            file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
        } finally {
            restore_error_handler();
        }
    }
}
