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

use PensoPay\PrestaShop\Api\Dto\Account;
use PensoPay\PrestaShop\Api\Exception\UnexpectedResponseException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccountTest extends TestCase
{
    private const PRIVATE_KEY = 'pk_fixture_0123456789abcdefPRIVATEwxyz';

    private static function fixture(): Account
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/../../../Fixtures/Api/account.json'), true);
        self::assertIsArray($data);

        return Account::fromArray($data);
    }

    public function testMapsEveryFieldOfFixture(): void
    {
        $expected = json_decode((string) file_get_contents(__DIR__ . '/../../../Fixtures/Api/account.json'), true);
        self::assertIsArray($expected);
        unset($expected['private_key']);

        $account = self::fixture();

        self::assertSame($expected, $account->toArray());
        self::assertSame(self::PRIVATE_KEY, $account->getPrivateKey());
    }

    public function testOnlyIdAndNameAreRequired(): void
    {
        $account = Account::fromArray(['id' => 1, 'name' => 'Shop', 'vat_number' => null]);

        self::assertNull($account->vatNumber);
        self::assertFalse($account->hasPrivateKey());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidData(): iterable
    {
        yield 'id missing' => [['name' => 'Shop']];
        yield 'id numeric string' => [['id' => '1', 'name' => 'Shop']];
        yield 'name missing' => [['id' => 1]];
        yield 'optional field wrong type' => [['id' => 1, 'name' => 'Shop', 'email' => 42]];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidData')]
    public function testRejectsMissingOrWronglyTypedField(array $data): void
    {
        $this->expectException(UnexpectedResponseException::class);

        Account::fromArray($data);
    }

    public function testPrivateKeyNeverLeaves(): void
    {
        $account = self::fixture();

        ob_start();
        var_dump($account);
        $dumps = [
            (string) ob_get_clean(),
            print_r($account, true),
            (string) json_encode($account),
            (string) json_encode($account->toArray()),
        ];

        foreach ($dumps as $dump) {
            self::assertStringNotContainsString('PRIVATE', $dump);
        }
    }

    public function testCannotBeSerialized(): void
    {
        $this->expectException(\LogicException::class);

        serialize(self::fixture());
    }

    public function testPrivateKeyNeverAppearsInStackTraceOfInvalidBody(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            Account::fromArray(['id' => 1, 'private_key' => self::PRIVATE_KEY]);
            self::fail('Expected UnexpectedResponseException.');
        } catch (UnexpectedResponseException $e) {
            self::assertStringNotContainsString('PRIVATE', $e->getTraceAsString());
            self::assertStringNotContainsString('PRIVATE', print_r($e->getTrace(), true));
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }
}
