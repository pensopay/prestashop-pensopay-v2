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

namespace PensoPay\PrestaShop\Tests\Unit\Api\Dto;

use PensoPay\PrestaShop\Api\Dto\PaymentMethods;
use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentMethodsTest extends TestCase
{
    public function testMapsFixture(): void
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/../../../Fixtures/Api/methods.json'), true);
        self::assertIsArray($data);

        $methods = PaymentMethods::fromArray($data);

        self::assertSame(['card', 'mobilepay', 'anyday'], $methods->all());
        self::assertTrue($methods->has('card'));
        self::assertFalse($methods->has('Card'));
        self::assertFalse($methods->has('klarna'));
    }

    public function testEmptyListIsValid(): void
    {
        self::assertTrue(PaymentMethods::fromArray(['methods' => []])->isEmpty());
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function invalidData(): iterable
    {
        yield 'missing' => [[]];
        yield 'object instead of list' => [['methods' => ['a' => 'card']]];
        yield 'non-string entry' => [['methods' => ['card', 1]]];
        yield 'empty entry' => [['methods' => ['']]];
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('invalidData')]
    public function testRejectsInvalidShape(array $data): void
    {
        $this->expectException(UnexpectedResponseException::class);

        PaymentMethods::fromArray($data);
    }
}
