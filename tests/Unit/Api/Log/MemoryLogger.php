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

use PensoPay\PrestaShop\Api\Log\ApiLogger;

final class MemoryLogger implements ApiLogger
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    public array $entries = [];

    public function __construct(private readonly bool $debug = false)
    {
    }

    public function error(string $message, array $context = []): void
    {
        $this->entries[] = ['level' => 'error', 'message' => $message, 'context' => $context];
    }

    public function debug(string $message, array $context = []): void
    {
        if ($this->debug) {
            $this->entries[] = ['level' => 'debug', 'message' => $message, 'context' => $context];
        }
    }

    public function isDebug(): bool
    {
        return $this->debug;
    }
}
