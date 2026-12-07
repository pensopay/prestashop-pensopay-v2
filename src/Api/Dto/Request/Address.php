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

namespace PensoPay\PrestaShop\Api\Dto\Request;

use PensoPay\PrestaShop\Api\SecretMask;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Billing or shipping address. Customer data: private, so only toArray() exposes it, and masked in dumps.
 */
final class Address
{
    // Every field except country identifies the customer.
    public const PERSONAL_FIELDS = ['name', 'address', 'city', 'zipcode', 'email', 'mobile_number', 'phone_number'];

    /** @var array<string, string|null> */
    private readonly array $fields;

    public function __construct(
        ?string $name = null,
        ?string $address = null,
        ?string $city = null,
        ?string $zipcode = null,
        ?string $country = null,
        ?string $email = null,
        ?string $mobileNumber = null,
        ?string $phoneNumber = null,
    ) {
        // PrestaShop stores missing values as '', which the API would validate as a value.
        $this->fields = array_map(
            static fn (?string $value): ?string => $value === null || trim($value) === '' ? null : trim($value),
            [
                'name' => $name,
                'address' => $address,
                'city' => $city,
                'zipcode' => $zipcode,
                'country' => $country,
                'email' => $email,
                'mobile_number' => $mobileNumber,
                'phone_number' => $phoneNumber,
            ]
        );
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter($this->fields, static fn (?string $value): bool => $value !== null);
    }

    /**
     * @return array<string, string|null>
     */
    public function __debugInfo(): array
    {
        $masked = [];
        foreach ($this->fields as $field => $value) {
            $masked[$field] = in_array($field, self::PERSONAL_FIELDS, true) && $value !== null ? SecretMask::MASK : $value;
        }

        return $masked;
    }
}
