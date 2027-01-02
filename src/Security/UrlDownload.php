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

use Blockberg\Media\Exception\UrlRefusedException;
use Blockberg\Media\Storage\TemporaryFile;

/**
 * Fetches a file from a web address, checking every address on the way.
 *
 * @internal
 */
final class UrlDownload
{
    private const MAX_REDIRECTS = 5;

    public function __construct(
        private readonly UrlGuard $guard,
        private readonly HttpFetcher $fetcher,
    ) {
    }

    /**
     * @return array{TemporaryFile, string} the file, and the name it had there
     */
    public function fetch(string $url, int $maxBytes): array
    {
        for ($step = 0; $step <= self::MAX_REDIRECTS; $step++) {
            $target = $this->guard->check($url);
            $file = new TemporaryFile();
            $output = $file->open('wb');
            try {
                $answer = $this->fetcher->fetch($target, $output, $maxBytes);
            } finally {
                fclose($output);
            }

            if ($answer['status'] === 200) {
                return [$file, $answer['name'] ?? rawurldecode(basename((string) parse_url($target->url, PHP_URL_PATH)))];
            }
            if ($answer['status'] < 300 || $answer['status'] > 399 || $answer['location'] === null) {
                throw new UrlRefusedException(sprintf('The server answered with status %d.', $answer['status']));
            }

            $url = self::follow($target, $answer['location']);
        }

        throw new UrlRefusedException('The address redirects too often.');
    }

    private static function follow(UrlTarget $from, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) === 1) {
            return $location;
        }

        $scheme = (string) parse_url($from->url, PHP_URL_SCHEME);
        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }

        $path = (string) parse_url($from->url, PHP_URL_PATH);
        $base = substr($from->url, 0, (int) strpos($from->url, '/', strlen($scheme) + 3));

        // Only other values for the same page.
        if (str_starts_with($location, '?')) {
            return $base . $path . $location;
        }

        return $base . (str_starts_with($location, '/') ? $location : substr($path, 0, (int) strrpos($path, '/') + 1) . $location);
    }
}
