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

namespace PensoPay\PrestaShop\Api\Exception;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * HTTP 422 with per-field errors. The message names only the fields.
 */
class ValidationException extends PaymentRejectedException
{
    /**
     * @param array<string, list<string>> $fieldErrors
     */
    public function __construct(
        string $message,
        ?int $statusCode,
        ?string $apiMessage,
        private readonly array $fieldErrors,
    ) {
        parent::__construct($message, $statusCode, $apiMessage);
    }

    /**
     * Keyed by field, nested fields dotted (e.g. "order.billing_address.zipcode").
     * The API's texts may echo submitted values, so don't log them.
     *
     * @return array<string, list<string>>
     */
    public function getFieldErrors(): array
    {
        return $this->fieldErrors;
    }
}
