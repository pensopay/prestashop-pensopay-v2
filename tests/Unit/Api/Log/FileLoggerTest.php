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

namespace PensoPay\PrestaShop\Tests\Unit\Api\Log;

use PensoPay\PrestaShop\Api\Log\FileLogger;
use PensoPay\PrestaShop\Api\Log\LogLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FileLoggerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/pensopay-log-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function entries(): array
    {
        $file = $this->dir . '/pensopay-' . date('Y-m-d') . '.log';
        if (!is_file($file)) {
            return [];
        }

        return array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($file, FILE_IGNORE_NEW_LINES) ?: []
        );
    }

    public function testErrorLevelSkipsDebug(): void
    {
        $logger = new FileLogger($this->dir, LogLevel::Error);

        $logger->debug('body', ['body' => '{}']);
        $logger->error("API failed\nforged line", ['status' => 500]);

        $entries = $this->entries();
        self::assertFalse($logger->isDebug());
        self::assertCount(1, $entries);
        self::assertSame('error', $entries[0]['level']);
        self::assertSame("API failed\nforged line", $entries[0]['message']);
        self::assertSame(['status' => 500], $entries[0]['context']);
    }

    public function testDebugLevelWritesBoth(): void
    {
        $logger = new FileLogger($this->dir, LogLevel::Debug);

        $logger->debug('request');
        $logger->error('failed');

        self::assertSame(['debug', 'error'], array_column($this->entries(), 'level'));
    }

    public function testMissingDirectoryIsIgnored(): void
    {
        (new FileLogger($this->dir . '/missing', LogLevel::Debug))->error('failed');

        $this->expectNotToPerformAssertions();
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function nonDebugValues(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'other case' => ['DEBUG'];
        yield 'garbage' => ['verbose'];
    }

    #[DataProvider('nonDebugValues')]
    public function testOnlyExactDebugValueEnablesDebug(?string $value): void
    {
        self::assertSame(LogLevel::Error, LogLevel::fromConfig($value));
        self::assertSame(LogLevel::Debug, LogLevel::fromConfig('debug'));
    }
}
