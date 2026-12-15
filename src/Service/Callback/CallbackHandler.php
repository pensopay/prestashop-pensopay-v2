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
 * Handles one callback type and action, e.g. payment.authorized. Registered in CallbackDispatcher.
 */
interface CallbackHandler
{
    /**
     * Return once the callback is processed or safely ignored.
     *
     * @throws \Throwable on a temporary error, e.g. the database is down: the endpoint answers 500 so pensopay retries
     */
    public function handle(Callback $callback): void;
}
