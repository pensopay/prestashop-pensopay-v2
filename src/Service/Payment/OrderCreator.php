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

namespace PensoPay\PrestaShop\Service\Payment;

use PensoPay\PrestaShop\Api\Dto\Payment;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Creates the order for an authorized payment. The callback and the return page both call it; it creates at most one order per cart.
 */
interface OrderCreator
{
    /**
     * @param Payment $payment from a verified callback or fetched from the API, never from the request
     *
     * @throws \Exception on a temporary failure, such as a lock timeout or a database error: the callback answers 500 so pensopay retries
     */
    public function create(Payment $payment): OrderCreation;
}
