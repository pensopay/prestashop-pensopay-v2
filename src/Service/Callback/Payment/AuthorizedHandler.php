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
use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;
use PensoPay\PrestaShop\Api\Log\ApiLogger;
use PensoPay\PrestaShop\Service\Callback\CallbackHandler;
use PensoPay\PrestaShop\Service\Payment\OrderCreator;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * payment.authorized: creates the order. The return page creates it instead when it is faster; OrderCreator makes sure only one does.
 */
final class AuthorizedHandler implements CallbackHandler
{
    public function __construct(
        private readonly OrderCreator $orders,
        private readonly ApiLogger $logger,
    ) {
    }

    /**
     * @throws \Exception from OrderCreator on a temporary failure, so pensopay retries
     */
    public function handle(Callback $callback): void
    {
        try {
            $payment = Payment::fromArray($callback->resource);
        } catch (UnexpectedResponseException $e) {
            // A retry sends the same body, so it would fail the same way.
            $this->logger->error('Ignored payment.authorized callback with unreadable payment', [
                'resource_id' => $callback->resourceId,
                'message' => $e->getMessage(),
            ]);

            return;
        }

        $result = $this->orders->create($payment);
        $this->logger->debug('Handled payment.authorized callback', ['payment_id' => $payment->id, 'result' => $result->name]);
    }
}
