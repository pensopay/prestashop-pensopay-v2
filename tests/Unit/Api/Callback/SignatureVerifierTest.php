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

use PensoPay\PrestaShop\Api\Callback\SignatureVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SignatureVerifierTest extends TestCase
{
    private const PRIVATE_KEY = 'pk_test_0123456789abcdefPRIVATEwxyz';
    private const BODY = '{"resource_id":1100000123,"event":"payment.authorized"}';
    // Precomputed, so the test doesn't repeat the implementation.
    private const SIGNATURE = '8cbd97ef823bf66707f53a0d4ce9d0bd803b6a422223b337535b97ee2dfc2e17';

    public function testAcceptsValidSignature(): void
    {
        self::assertTrue((new SignatureVerifier(self::PRIVATE_KEY))->isValid(self::BODY, self::SIGNATURE));
    }

    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function invalidCallbacks(): iterable
    {
        yield 'tampered body' => [self::PRIVATE_KEY, str_replace('authorized', 'captured', self::BODY), self::SIGNATURE];
        yield 're-encoded json' => [self::PRIVATE_KEY, (string) json_encode(json_decode(self::BODY), JSON_PRETTY_PRINT), self::SIGNATURE];
        yield 'wrong signature' => [self::PRIVATE_KEY, self::BODY, str_repeat('0', 64)];
        yield 'empty signature' => [self::PRIVATE_KEY, self::BODY, ''];
        yield 'missing signature' => [self::PRIVATE_KEY, self::BODY, null];
        yield 'no private key' => ['', self::BODY, self::SIGNATURE];
    }

    #[DataProvider('invalidCallbacks')]
    public function testRejectsInvalidCallback(string $privateKey, string $body, ?string $signature): void
    {
        self::assertFalse((new SignatureVerifier($privateKey))->isValid($body, $signature));
    }

    public function testPrivateKeyNotExposed(): void
    {
        $verifier = new SignatureVerifier(self::PRIVATE_KEY);

        self::assertStringNotContainsString('PRIVATE', print_r($verifier, true));
        $this->expectException(\LogicException::class);
        serialize($verifier);
    }
}
