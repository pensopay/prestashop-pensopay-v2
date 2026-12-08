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
 * Why PaymentGuard refused to create a payment. The controller maps each case to a customer message.
 */
enum PaymentRejection: string
{
    case InvalidCart = 'invalid_cart';
    case NotOwner = 'not_owner';
    case OrderExists = 'order_exists';
    case NotAvailable = 'not_available';
    case MethodNotAllowed = 'method_not_allowed';
}
