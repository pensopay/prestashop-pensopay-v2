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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Checkout;

use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MethodCatalogTest extends TestCase
{
    // pensopay.php can't load src/ on old PHP, so it keeps its own copy of the list.
    public function testDefaultEnabledMethodsMatchModuleFile(): void
    {
        $module = (string) file_get_contents(dirname(__DIR__, 4) . '/pensopay.php');
        $expected = "DEFAULT_ENABLED_METHODS = ['" . implode("', '", MethodCatalog::methods()) . "'];";

        self::assertStringContainsString($expected, $module);
    }

    public function testUnknownMethodIsRejected(): void
    {
        self::assertFalse(MethodCatalog::has('klarna'));
        self::assertFalse(MethodCatalog::has('Card'));

        $this->expectException(\InvalidArgumentException::class);
        MethodCatalog::logos('klarna');
    }

    /**
     * @return iterable<string, array{string, string|null, string|null}>
     */
    public static function labels(): iterable
    {
        yield 'card with known brand' => ['card', 'visa', 'Visa'];
        yield 'card brand with separator' => ['card', 'American-Express', 'American Express'];
        yield 'card with unknown brand' => ['card', 'unionpay', null];
        yield 'card without brand' => ['card', null, null];
        yield 'single-brand method' => ['mobilepay', null, 'MobilePay'];
        yield 'unknown method' => ['viabill', null, 'Viabill'];
    }

    #[DataProvider('labels')]
    public function testLabel(string $method, ?string $brand, ?string $expected): void
    {
        self::assertSame($expected, MethodCatalog::label($method, $brand));
    }

    // The translation extractor only finds literal strings, so the provider must spell out each default CTA.
    public function testProviderTranslatesEveryDefaultCta(): void
    {
        $provider = (string) file_get_contents(dirname(__DIR__, 4) . '/src/PrestaShop/PaymentOptionsProvider.php');

        foreach (MethodCatalog::methods() as $method) {
            $call = "'{$method}' => \$translator->trans('" . MethodCatalog::defaultCta($method) . "', [], 'Modules.Pensopay.Shop')";
            self::assertStringContainsString($call, $provider);
        }
    }

    // A missing file would show a broken image at checkout.
    public function testEveryLogoExists(): void
    {
        $dir = dirname(__DIR__, 4) . '/views/img/methods/';

        foreach (MethodCatalog::methods() as $method) {
            self::assertNotEmpty(MethodCatalog::logos($method), "{$method} has no logos");
            foreach (MethodCatalog::logos($method) as $file => $brand) {
                self::assertFileExists($dir . $file, "Logo for {$method}");
                // The brand names title the logo strip, which tells which cards are accepted.
                self::assertNotSame('', trim($brand), "Alt text for {$file}");
            }
        }
    }
}
