<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

namespace Blockberg\Media\Security;

use Blockberg\Media\Exception\FileTypeException;

/**
 * Keeps of an SVG file what draws, and nothing that runs or loads. A list of what is allowed: what is not on it goes.
 *
 * @internal
 */
final class SvgSanitizer
{
    private const SVG = 'http://www.w3.org/2000/svg';
    private const XLINK = 'http://www.w3.org/1999/xlink';

    private const ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'switch', 'style',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'image',
        'text', 'tspan', 'textPath', 'marker', 'pattern', 'mask', 'clipPath',
        'linearGradient', 'radialGradient', 'stop', 'filter',
        'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting',
        'feDisplacementMap', 'feDistantLight', 'feDropShadow', 'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR',
        'feGaussianBlur', 'feMerge', 'feMergeNode', 'feMorphology', 'feOffset', 'fePointLight', 'feSpecularLighting',
        'feSpotLight', 'feTile', 'feTurbulence',
    ];

    private const ATTRIBUTES = [
        'id', 'class', 'style', 'lang', 'role', 'version', 'viewBox', 'preserveAspectRatio', 'transform', 'type', 'media',
        'x', 'y', 'x1', 'x2', 'y1', 'y2', 'z', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'fr', 'dx', 'dy', 'd', 'points',
        'width', 'height', 'pathLength', 'rotate', 'textLength', 'lengthAdjust', 'startOffset', 'method', 'spacing',
        'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap',
        'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'color', 'opacity', 'display',
        'visibility', 'overflow', 'clip', 'clip-path', 'clip-rule', 'mask', 'filter', 'paint-order', 'vector-effect',
        'shape-rendering', 'image-rendering', 'text-rendering', 'color-interpolation', 'color-interpolation-filters',
        'mix-blend-mode', 'isolation', 'enable-background', 'transform-origin',
        'font', 'font-family', 'font-size', 'font-size-adjust', 'font-stretch', 'font-style', 'font-variant',
        'font-weight', 'letter-spacing', 'word-spacing', 'text-anchor', 'text-decoration', 'dominant-baseline',
        'alignment-baseline', 'baseline-shift', 'direction', 'unicode-bidi', 'writing-mode', 'kerning',
        'gradientUnits', 'gradientTransform', 'spreadMethod', 'offset', 'stop-color', 'stop-opacity',
        'patternUnits', 'patternContentUnits', 'patternTransform', 'maskUnits', 'maskContentUnits', 'clipPathUnits',
        'marker', 'marker-start', 'marker-mid', 'marker-end', 'markerUnits', 'markerWidth', 'markerHeight', 'orient',
        'refX', 'refY', 'filterUnits', 'primitiveUnits', 'in', 'in2', 'result', 'mode', 'operator', 'values',
        'k1', 'k2', 'k3', 'k4', 'order', 'kernelMatrix', 'divisor', 'bias', 'targetX', 'targetY', 'edgeMode',
        'kernelUnitLength', 'preserveAlpha', 'surfaceScale', 'diffuseConstant', 'specularConstant', 'specularExponent',
        'lighting-color', 'scale', 'xChannelSelector', 'yChannelSelector', 'azimuth', 'elevation', 'pointsAtX',
        'pointsAtY', 'pointsAtZ', 'limitingConeAngle', 'flood-color', 'flood-opacity', 'tableValues', 'slope',
        'intercept', 'amplitude', 'exponent', 'stdDeviation', 'baseFrequency', 'numOctaves', 'seed', 'stitchTiles',
        'radius', 'aria-label', 'aria-hidden', 'aria-labelledby', 'aria-describedby', 'focusable',
    ];

    /**
     * @throws FileTypeException when the file is not an SVG picture
     */
    public static function clean(string $svg): string
    {
        // Other encodings could hide markup from this check and show it to a browser.
        if (!mb_check_encoding($svg, 'UTF-8') || preg_match('/^\s*+(\xEF\xBB\xBF)?+\s*+<\?xml[^>]*encoding\s*+=\s*+["\'](?!utf-?8["\'])/i', $svg) !== 0) {
            throw new FileTypeException('The SVG file has to be in UTF-8.');
        }

        // A DOCTYPE may define entities, which can hide markup or grow without end. The plain one some programs write
        // is harmless.
        $svg = (string) preg_replace('/<!DOCTYPE\s+svg(\s+PUBLIC\s+"[^"<>]*"\s*"[^"<>]*")?\s*>/i', '', $svg);
        if (stripos($svg, '<!DOCTYPE') !== false || stripos($svg, '<!ENTITY') !== false) {
            throw new FileTypeException('An SVG file with its own document type is not allowed.');
        }

        $svg = ltrim($svg, "\xEF\xBB\xBF \t\r\n");
        if ($svg === '') {
            throw new FileTypeException('The SVG file is empty.');
        }

        $document = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadXML($svg, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }

        $root = $document->documentElement;
        if (!$loaded || $root === null || $root->localName !== 'svg' || $root->namespaceURI !== self::SVG) {
            throw new FileTypeException('The file is not an SVG picture.');
        }

        self::cleanElement($root);

        // Only the picture: what stands beside it, such as a style sheet instruction, is left behind.
        $result = $document->saveXML($root);
        if ($result === false) {
            throw new FileTypeException('The SVG file can\'t be read.');
        }

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $result . "\n";
    }

    private static function cleanElement(\DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes, false) as $attribute) {
            if (!self::isAllowed($element, $attribute)) {
                $element->removeAttributeNode($attribute);
            }
        }

        foreach (iterator_to_array($element->childNodes, false) as $child) {
            if ($child instanceof \DOMElement) {
                if ($child->namespaceURI !== self::SVG || !in_array($child->localName, self::ELEMENTS, true)) {
                    $element->removeChild($child);
                } elseif ($child->localName === 'style' && !self::isSafeStyle($child)) {
                    $element->removeChild($child);
                } else {
                    self::cleanElement($child);
                }
            } elseif (!$child instanceof \DOMText) {
                // Comments and instructions. CDATA is text.
                $element->removeChild($child);
            }
        }
    }

    private static function isAllowed(\DOMElement $element, \DOMAttr $attribute): bool
    {
        $name = $attribute->localName;
        if ($name === 'href' && in_array($attribute->namespaceURI, [null, '', self::XLINK], true)) {
            return self::isSafeReference($element, $attribute->value);
        }
        if ($attribute->prefix === 'xml') {
            return $name === 'space' || $name === 'lang';
        }

        return ($attribute->namespaceURI ?? '') === ''
            && in_array($name, self::ATTRIBUTES, true)
            && self::isSafeCss($attribute->value);
    }

    /** To something in the same file, or a picture written into it. */
    private static function isSafeReference(\DOMElement $element, string $value): bool
    {
        if (preg_match('/^\s*#[^\s]*\s*$/', $value) === 1) {
            return true;
        }

        return $element->localName === 'image'
            && preg_match('#^\s*data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]*$#i', $value) === 1;
    }

    /** Only text: an element in it splits a forbidden word for this check, and is skipped by the browser. */
    private static function isSafeStyle(\DOMElement $style): bool
    {
        return $style->firstElementChild === null && self::isSafeCss($style->textContent);
    }

    /**
     * CSS that loads nothing. A backslash could write a forbidden word in another way. A check that fails, because the
     * text is too much for it, refuses.
     */
    private static function isSafeCss(string $css): bool
    {
        if (preg_match('/\\\\|@import|@font-face|@namespace|expression\s*\(|javascript:|-moz-binding|behavior\s*:|image-set|src\s*\(|<|\/\*/i', $css) !== 0) {
            return false;
        }

        // url(#name) points into the file itself.
        return preg_match('/url\s*+\((?!\s*+["\']?+\s*+#)/i', $css) === 0;
    }
}
