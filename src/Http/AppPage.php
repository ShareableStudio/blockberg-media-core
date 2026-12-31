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

namespace Blockberg\Media\Http;

use Blockberg\Media\Config;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * The page of the screens: an empty page that loads the script, which asks the API for everything.
 *
 * @internal
 */
final class AppPage
{
    /** What the page itself reads from its address; the rest belongs to the application and stays. */
    private const OWN_VALUES = ['r', 'locale', 'picker', 'name', 'v'];

    /**
     * @param list<string> $styles
     */
    public function __construct(
        private readonly Assets $assets,
        private readonly string $mediaUrl,
        private readonly array $styles = [],
        private readonly ?string $title = null,
        private readonly ?string $logo = null,
        private readonly ?string $locale = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $query
     */
    public function show(array $query): ResponseInterface
    {
        $locale = $this->locale ?? (in_array($query['locale'] ?? null, Config::LOCALES, true) ? $query['locale'] : '');
        $styles = array_map(static fn (string $style): string => '<link rel="stylesheet" href="' . self::escape($style) . '">', $this->styles);

        return $this->page(200, $locale, sprintf(
            '<link rel="stylesheet" href="%s">%s<script type="module" src="%s"></script>',
            $this->asset(Assets::APP_STYLE, $query),
            implode('', $styles),
            $this->asset(Assets::APP_SCRIPT, $query),
        ), '<div id="app"' . $this->look() . '></div><noscript>Blockberg Media needs JavaScript.</noscript>');
    }

    public function refuse(string $reason): ResponseInterface
    {
        return $this->page(403, 'en', '', '<p>' . self::escape($reason) . '</p>');
    }

    /** What the screens show of the application, as attributes; none when nothing was set. */
    private function look(): string
    {
        return ($this->title === null ? '' : ' data-title="' . self::escape(self::trimmed($this->title)) . '"')
            . ($this->logo === null ? '' : ' data-logo="' . self::escape($this->logo) . '"')
            . ($this->locale === null ? '' : ' data-fixed-locale');
    }

    /** Also without the spaces trim() doesn't know: a title of only those would leave the page without a name. */
    private static function trimmed(string $title): string
    {
        return preg_replace('/^[\s\p{Z}\x{200B}\x{FEFF}]+|[\s\p{Z}\x{200B}\x{FEFF}]+$/u', '', $title) ?? trim($title);
    }

    private function page(int $status, string $locale, string $head, string $body): ResponseInterface
    {
        $language = $locale === '' ? '' : sprintf(' lang="%s" data-locale="%1$s"', $locale);
        // A page always needs a name. Without a title the screens put it in the language of the user.
        $title = self::trimmed($this->title ?? 'Blockberg Media');
        $title = $title === '' ? 'Library' : $title;
        $html = '<!DOCTYPE html><html' . $language . '><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . self::escape($title) . '</title>' . $head . '</head><body>' . $body . '</body></html>';

        return new Response($status, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => $this->policy(),
        ], $html);
    }

    /** Only our own script runs, and only pages of the same site may show the library in a frame. */
    private function policy(): string
    {
        $media = "'self'";
        $origin = Config::originOf($this->mediaUrl);
        if ($origin !== '') {
            $media .= ' ' . $origin;
        }

        return implode('; ', [
            "default-src 'none'",
            "script-src 'self'",
            "style-src 'self'",
            "font-src 'self'",
            "connect-src 'self'",
            "img-src $media blob: data:",
            "media-src $media",
            "frame-ancestors 'self'",
            "base-uri 'none'",
            "form-action 'none'",
        ]);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function asset(string $name, array $query): string
    {
        $values = ['r' => 'asset', 'name' => $name, 'v' => $this->assets->version($name)];

        return self::escape('?' . http_build_query(array_diff_key($query, array_flip(self::OWN_VALUES)) + $values));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
