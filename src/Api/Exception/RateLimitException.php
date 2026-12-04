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
 * HTTP 429. The request was not executed, so it is safe to retry after getRetryAfter().
 */
class RateLimitException extends PensopayException
{
    public function __construct(
        string $message,
        ?int $statusCode,
        ?string $apiMessage,
        private readonly ?int $retryAfter,
    ) {
        parent::__construct($message, $statusCode, $apiMessage);
    }

    /**
     * Seconds from the Retry-After header, or null if absent or not in seconds.
     */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
