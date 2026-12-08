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

use PensoPay\PrestaShop\Service\Checkout\LogoStrip;
use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;
use PHPUnit\Framework\TestCase;

final class LogoStripTest extends TestCase
{
    public function testLogosAreScaledToOneHeightAndPlacedSideBySide(): void
    {
        $svg = LogoStrip::compose([
            '<svg viewBox="0 0 300 100"></svg>',
            '<svg width="50px" height="100px"></svg>',
        ], 'A & B');

        $xml = new \SimpleXMLElement($svg);
        self::assertSame('A & B', (string) $xml->title);
        self::assertSame('88', (string) $xml['width']);
        self::assertSame(['0', '76'], [(string) $xml->image[0]['x'], (string) $xml->image[1]['x']]);
        self::assertSame(['72', '12'], [(string) $xml->image[0]['width'], (string) $xml->image[1]['width']]);
    }

    // Catches a brand file the size parsing can't read, before it breaks the card logo at checkout.
    public function testEveryCatalogLogoCanBeComposed(): void
    {
        $dir = dirname(__DIR__, 4) . '/views/img/methods/';

        foreach (MethodCatalog::methods() as $method) {
            $svgs = array_map(static fn (string $file): string => (string) file_get_contents($dir . $file), array_keys(MethodCatalog::logos($method)));
            $xml = new \SimpleXMLElement(LogoStrip::compose($svgs, $method));
            self::assertCount(count($svgs), $xml->image, $method);
            self::assertGreaterThan(0, (float) $xml['width'], $method);
        }
    }

    public function testFileWithoutSizeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LogoStrip::compose(['<svg></svg>'], 'X');
    }
}
