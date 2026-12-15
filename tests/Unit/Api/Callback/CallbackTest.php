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

namespace PensoPay\PrestaShop\Tests\Unit\Api\Callback;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Api\Callback\InvalidCallbackException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CallbackTest extends TestCase
{
    private const BODY = '{"type":"recurring","event":"recurring.refunded","message":"","resource_id":1100000123,"resource":{"id":1100000123,"state":"refunded"}}';

    public function testParsesCallback(): void
    {
        $callback = Callback::fromJson(self::BODY);

        self::assertSame('recurring', $callback->type);
        self::assertSame('refunded', $callback->action);
        self::assertSame(1100000123, $callback->resourceId);
        self::assertSame('refunded', $callback->resource['state']);
        self::assertSame(hash('sha256', self::BODY), $callback->bodyHash);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'malformed json' => ['{"type":"payment",'];
        yield 'missing event' => ['{"type":"payment","resource_id":1,"resource":{}}'];
        yield 'event of another type' => ['{"type":"payment","event":"recurring.authorized","resource_id":1,"resource":{}}'];
        yield 'resource_id as string' => ['{"type":"payment","event":"payment.authorized","resource_id":"1","resource":{}}'];
    }

    #[DataProvider('invalidBodies')]
    public function testRejectsInvalidBody(string $body): void
    {
        $this->expectException(InvalidCallbackException::class);
        Callback::fromJson($body);
    }
}
