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

namespace PensoPay\PrestaShop\Service\Callback\Payment;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Service\Callback\CallbackHandler;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * payment.authorized. Only logs for now: ENG-3784 marks the order paid here, after checking amount, currency and test mode.
 */
final class AuthorizedHandler implements CallbackHandler
{
    public function __construct(
        private readonly ApiLogger $logger,
    ) {
    }

    public function handle(Callback $callback): void
    {
        $this->logger->debug('Received payment.authorized callback', ['resource_id' => $callback->resourceId]);
    }
}
