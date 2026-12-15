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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What OrderCreator did with an authorized payment.
 */
enum OrderCreation
{
    case Created;
    // The payment's order was created earlier, e.g. by the return page before the callback arrived.
    case Exists;
    // The cart already has an order from another payment; this one was cancelled.
    case Duplicate;
    // No transaction for the payment, e.g. a payment made outside this shop.
    case UnknownPayment;
    // The payment is not authorized or captured, so there is nothing to create.
    case NotAuthorized;
}
