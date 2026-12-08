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

namespace PensoPay\PrestaShop\Service\Checkout;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Joins several logos into one SVG, since PaymentOption::setLogo() takes a single image.
 */
final class LogoStrip
{
    private const HEIGHT = 24;
    private const GAP = 4;

    /**
     * @param list<string> $svgs SVG documents, in display order
     */
    public static function compose(array $svgs, string $title): string
    {
        $images = '';
        $x = 0.0;
        foreach ($svgs as $svg) {
            $width = round(self::aspectRatio($svg) * self::HEIGHT, 2);
            // An SVG shown through <img> can't load other files, so each logo is embedded as a data URI.
            $images .= sprintf(
                '<image x="%s" y="0" width="%s" height="%d" xlink:href="data:image/svg+xml;base64,%s"/>',
                $x,
                $width,
                self::HEIGHT,
                base64_encode($svg)
            );
            $x = round($x + $width + self::GAP, 2);
        }
        $total = max(0.0, $x - self::GAP);

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="%1$s" height="%2$d" viewBox="0 0 %1$s %2$d"><title>%3$s</title>%4$s</svg>',
            $total,
            self::HEIGHT,
            htmlspecialchars($title, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
            $images
        );
    }

    // Width over height from the root element's viewBox, else its width/height attributes.
    private static function aspectRatio(string $svg): float
    {
        if (!preg_match('/<svg\b[^>]*>/i', $svg, $root)) {
            throw new \InvalidArgumentException('Not an SVG document.');
        }
        if (preg_match('/\sviewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $root[0], $box)
            && (float) $box[2] > 0) {
            return (float) $box[1] / (float) $box[2];
        }
        if (preg_match('/\swidth\s*=\s*["\']([\d.]+)/i', $root[0], $w)
            && preg_match('/\sheight\s*=\s*["\']([\d.]+)/i', $root[0], $h)
            && (float) $h[1] > 0) {
            return (float) $w[1] / (float) $h[1];
        }

        throw new \InvalidArgumentException('SVG has no viewBox or size.');
    }
}
