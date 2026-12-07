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

namespace PensoPay\PrestaShop\Tests\Unit;

use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TranslationsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        foreach (glob(self::ROOT . '/translations/*', GLOB_ONLYDIR) ?: [] as $dir) {
            yield basename($dir) => [basename($dir)];
        }
    }

    // Every literal trans() string and catalog CTA must have a non-empty target in every shipped locale.
    #[DataProvider('locales')]
    public function testEveryStringIsTranslated(string $locale): void
    {
        $translated = self::loadLocale($locale);

        foreach (self::usedStrings() as [$domain, $source]) {
            self::assertNotSame(
                '',
                $translated[$domain][$source] ?? '',
                sprintf('Missing %s translation in %s: "%s"', $locale, $domain, $source)
            );
        }
    }

    /**
     * @return list<array{string, string}> [domain file prefix, source]
     */
    private static function usedStrings(): array
    {
        $files = [self::ROOT . '/pensopay.php'];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/src'));
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        $strings = [];
        foreach ($files as $path) {
            preg_match_all("/->trans\(\s*'((?:[^'\\\\]|\\\\.)*)'.*?'(Modules\.Pensopay\.\w+)'/s", (string) file_get_contents($path), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $strings[] = [str_replace('.', '', $match[2]), stripslashes($match[1])];
            }
        }

        foreach (MethodCatalog::methods() as $method) {
            $strings[] = ['ModulesPensopayShop', MethodCatalog::defaultCta($method)];
        }

        return $strings;
    }

    /**
     * @return array<string, array<string, string>> domain => source => target
     */
    private static function loadLocale(string $locale): array
    {
        $translated = [];
        foreach (glob(self::ROOT . "/translations/{$locale}/*.{$locale}.xlf") ?: [] as $path) {
            $domain = explode('.', basename($path))[0];
            $xml = simplexml_load_file($path);
            self::assertNotFalse($xml, "Invalid XLIFF: {$path}");
            $xml->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:1.2');
            foreach ($xml->xpath('//x:trans-unit') ?: [] as $unit) {
                $translated[$domain][(string) $unit->source] = trim((string) $unit->target);
            }
        }

        return $translated;
    }
}
