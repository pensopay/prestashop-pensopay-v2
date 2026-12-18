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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Callback;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Service\Callback\CallbackEventLog;

// CallbackEventRepository's rules without the database; taking over stuck rows is left to the database.
final class InMemoryEventLog implements CallbackEventLog
{
    /** @var array<string, string> body hash => processing, processed or failed */
    public array $results = [];

    public bool $failOnClaim = false;

    public function claim(Callback $callback): bool
    {
        if ($this->failOnClaim) {
            throw new \RuntimeException('database unavailable');
        }

        $result = $this->results[$callback->bodyHash] ?? null;
        if ($result !== null && $result !== 'failed') {
            return false;
        }

        $this->results[$callback->bodyHash] = 'processing';

        return true;
    }

    public function markProcessed(Callback $callback): void
    {
        $this->results[$callback->bodyHash] = 'processed';
    }

    public function markFailed(Callback $callback): void
    {
        $this->results[$callback->bodyHash] = 'failed';
    }
}
