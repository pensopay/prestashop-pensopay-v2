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

namespace PensoPay\PrestaShop\Tests\Unit\Api;

use PensoPay\PrestaShop\Api\ApiVersion;
use PHPUnit\Framework\TestCase;

final class ApiVersionTest extends TestCase
{
    public function testHeaderVersionHasDocumentedFormat(): void
    {
        // The API answers 400 to an unknown version.
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}\.[a-z]+$/', ApiVersion::HEADER_VERSION);
    }
}
