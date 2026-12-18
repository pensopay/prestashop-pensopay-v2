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

namespace PensoPay\PrestaShop\Service\Callback;

use PensoPay\PrestaShop\Api\Callback\Callback;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Records each handled callback, so a repeated delivery is processed only once: claim, handle, then mark the result.
 */
interface CallbackEventLog
{
    /**
     * @return bool false when the event was processed already or is being processed
     *
     * @throws \RuntimeException
     */
    public function claim(Callback $callback): bool;

    /**
     * @throws \RuntimeException
     */
    public function markProcessed(Callback $callback): void;

    /**
     * A failed event can be claimed again, so pensopay's retry processes it.
     *
     * @throws \RuntimeException
     */
    public function markFailed(Callback $callback): void;
}
