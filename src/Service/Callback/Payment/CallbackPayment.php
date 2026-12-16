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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Reads the payment from a payment callback's resource.
 */
final class CallbackPayment
{
    /**
     * @return Payment|null null when the resource is unreadable; logged, and the callback should be answered 200
     */
    public static function read(Callback $callback, ApiLogger $logger): ?Payment
    {
        try {
            return Payment::fromArray($callback->resource);
        } catch (UnexpectedResponseException $e) {
            // A retry sends the same body, so it would fail the same way.
            $logger->error('Ignored payment.' . $callback->action . ' callback with unreadable payment', [
                'resource_id' => $callback->resourceId,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
