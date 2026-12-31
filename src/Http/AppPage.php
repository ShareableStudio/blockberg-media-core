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

use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * The page of the screens: an empty page that loads the script, which asks the API for everything.
 *
 * @internal
 */
final class AppPage
{
    private const LOCALES = ['en', 'vi'];

    /** What the page itself reads from its address; the rest belongs to the application and stays. */
    private const OWN_VALUES = ['r', 'locale', 'picker', 'name', 'v'];

    public function __construct(
        private readonly Assets $assets,
        private readonly string $mediaUrl,
    ) {
    }

    /**
     * @param array<array-key, mixed> $query
     */
    public function show(array $query): ResponseInterface
    {
        $locale = in_array($query['locale'] ?? null, self::LOCALES, true) ? $query['locale'] : '';

        return $this->page(200, $locale, sprintf(
            '<link rel="stylesheet" href="%s"><script type="module" src="%s"></script>',
            $this->asset(Assets::APP_STYLE, $query),
            $this->asset(Assets::APP_SCRIPT, $query),
        ), '<div id="app"></div><noscript>Blockberg Media needs JavaScript.</noscript>');
    }

    public function refuse(string $reason): ResponseInterface
    {
        return $this->page(403, 'en', '', '<p>' . self::escape($reason) . '</p>');
    }

    private function page(int $status, string $locale, string $head, string $body): ResponseInterface
    {
        $language = $locale === '' ? '' : sprintf(' lang="%s" data-locale="%1$s"', $locale);
        $html = '<!DOCTYPE html><html' . $language . '><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Blockberg Media</title>' . $head . '</head><body>' . $body . '</body></html>';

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
        if (preg_match('#^https?://[a-z0-9.\-]+(:\d+)?(?=/|$)#i', $this->mediaUrl, $origin) === 1) {
            $media .= ' ' . $origin[0];
        }

        return implode('; ', [
            "default-src 'none'",
            "script-src 'self'",
            "style-src 'self'",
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
