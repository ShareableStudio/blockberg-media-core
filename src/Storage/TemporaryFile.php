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

namespace Blockberg\Media\Storage;

use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\StorageException;

/**
 * A file outside the library, for checking and changing content before it is stored. Gone with the object.
 *
 * @internal
 */
final class TemporaryFile
{
    public readonly string $path;

    public function __construct()
    {
        $path = @tempnam(sys_get_temp_dir(), 'bbm');
        if ($path === false) {
            throw new StorageException('Could not create a temporary file.');
        }

        $this->path = $path;
    }

    /**
     * @param resource $stream
     *
     * @throws FileTooLargeException
     */
    public static function fromStream($stream, ?int $maxBytes = null): self
    {
        $file = new self();
        $handle = $file->open('wb');

        try {
            $copied = stream_copy_to_stream($stream, $handle, $maxBytes === null ? null : $maxBytes + 1);
        } finally {
            fclose($handle);
        }

        if ($copied === false) {
            throw new StorageException('Could not write a temporary file.');
        }
        if ($maxBytes !== null && $copied > $maxBytes) {
            throw new FileTooLargeException(sprintf('The file is larger than %s MB.', round($maxBytes / 1048576, 1)));
        }

        return $file;
    }

    public static function fromString(string $content): self
    {
        $file = new self();
        $file->replace($content);

        return $file;
    }

    /**
     * Takes over the content of another file, which is then gone.
     *
     * @throws StorageException
     */
    public function take(string $path): void
    {
        // A link would be moved itself, and still show a file that is somewhere else.
        if (is_link($path) || !is_file($path)) {
            throw new StorageException('The file with the new content does not exist.');
        }
        if (realpath($path) !== realpath($this->path) && !@rename($path, $this->path)) {
            throw new StorageException('Could not write a temporary file.');
        }
    }

    public function content(): string
    {
        $content = @file_get_contents($this->path);
        if ($content === false) {
            throw new StorageException('Could not read a temporary file.');
        }

        return $content;
    }

    public function replace(string $content): void
    {
        if (@file_put_contents($this->path, $content) !== strlen($content)) {
            throw new StorageException('Could not write a temporary file.');
        }
    }

    public function size(): int
    {
        clearstatcache(true, $this->path);

        return (int) filesize($this->path);
    }

    /**
     * @return resource
     */
    public function open(string $mode = 'rb')
    {
        $handle = @fopen($this->path, $mode);
        if ($handle === false) {
            throw new StorageException('Could not open a temporary file.');
        }

        return $handle;
    }

    public function __destruct()
    {
        @unlink($this->path);
    }
}
