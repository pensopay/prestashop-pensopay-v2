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
 * Routes a callback to the handler for its type and action. New types, such as subscriptions,
 * only need handlers registered here; the callback controller stays the same.
 */
final class CallbackDispatcher
{
    /**
     * @param array<string, array<string, CallbackHandler>> $handlers type => action => handler,
     *                                                                e.g. ['payment' => ['authorized' => $handler]]
     */
    public function __construct(
        private readonly array $handlers,
    ) {
    }

    /**
     * @return bool false when no handler is registered for the type and action
     *
     * @throws \Throwable whatever the handler throws
     */
    public function dispatch(Callback $callback): bool
    {
        $handler = $this->handlers[$callback->type][$callback->action] ?? null;
        if ($handler === null) {
            return false;
        }

        $handler->handle($callback);

        return true;
    }
}
