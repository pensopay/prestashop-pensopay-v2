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
 * Not psr/log: PrestaShop 8 ships psr/log 1.x and PrestaShop 9 ships 3.x, with incompatible signatures.
 * Callers must mask context with LogMasker first. Implementations must never throw.
 */
interface ApiLogger
{
    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void;

    /**
     * Ignored unless isDebug().
     *
     * @param array<string, mixed> $context
     */
    public function debug(string $message, array $context = []): void;

    /**
     * Lets callers skip building debug context, such as masked bodies.
     */
    public function isDebug(): bool;
}
