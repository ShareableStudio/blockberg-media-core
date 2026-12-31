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

use Blockberg\Media\Exception\ConfigException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * The built script and style files of the screens. They hold nothing private, so anyone may load them.
 *
 * @internal
 */
final class Assets
{
    public const APP_SCRIPT = 'app.js';
    public const APP_STYLE = 'app.css';
    public const PICKER = 'picker.js';

    /** The only files that are ever sent. */
    private const TYPES = [
        self::APP_SCRIPT => 'text/javascript; charset=utf-8',
        self::APP_STYLE => 'text/css; charset=utf-8',
        self::PICKER => 'text/javascript; charset=utf-8',
    ];

    public function __construct(
        private readonly string $folder,
    ) {
    }

    /** Null when there is no such file. */
    public function respond(string $name, string $knownTag = ''): ?ResponseInterface
    {
        if (!isset(self::TYPES[$name])) {
            return null;
        }

        $tag = '"' . $this->version($name) . '"';
        $headers = Responder::SAFE_HEADERS + [
            'Content-Type' => self::TYPES[$name],
            // Asked again each time, answered with 304 while it is the same: an update is seen at once.
            'Cache-Control' => 'no-cache',
            'ETag' => $tag,
        ];

        return $knownTag === $tag
            ? new Response(304, $headers)
            : new Response(200, $headers, (string) file_get_contents($this->file($name)));
    }

    public function version(string $name): string
    {
        return substr((string) hash_file('sha256', $this->file($name)), 0, 16);
    }

    private function file(string $name): string
    {
        $file = $this->folder . '/' . $name;

        return is_file($file)
            ? $file
            : throw new ConfigException('The screens are not built. In a copy of the repository, run "make frontend".');
    }
}
