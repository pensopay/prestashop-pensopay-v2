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

namespace PensoPay\PrestaShop\Api\Dto;

use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * GET /methods. Names are kept as the API returns them ("card", "mobilepay", ...).
 */
final class PaymentMethods
{
    /**
     * @param list<string> $methods
     */
    private function __construct(
        private readonly array $methods,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedResponseException
     */
    public static function fromArray(array $data): self
    {
        if (!array_key_exists('methods', $data) || !is_array($data['methods']) || !array_is_list($data['methods'])) {
            throw UnexpectedResponseException::invalidBody('Field "methods" is missing or not a list.');
        }

        foreach ($data['methods'] as $index => $method) {
            if (!is_string($method) || $method === '') {
                throw UnexpectedResponseException::invalidBody(sprintf('Entry %d of "methods" is not a method name.', $index));
            }
        }

        return new self($data['methods']);
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->methods;
    }

    // Case-sensitive.
    public function has(string $method): bool
    {
        return in_array($method, $this->methods, true);
    }

    public function isEmpty(): bool
    {
        return $this->methods === [];
    }
}
