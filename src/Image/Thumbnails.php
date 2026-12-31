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

namespace Blockberg\Media\Image;

use Blockberg\Media\Storage\PrivateFiles;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;
use Blockberg\Media\Storage\TemporaryFile;

/**
 * Small pictures for the lists, made when they are first asked for.
 *
 * @internal
 */
final class Thumbnails
{
    /** Only these, so nobody can fill the disk by asking for every size. */
    public const SIZES = [160, 320, 640];

    private const AREA = 'thumbnails';

    public function __construct(
        private readonly PrivateFiles $files,
        private readonly ?ImageDriver $driver,
    ) {
    }

    public function mimeFor(string $mime): string
    {
        if ($this->driver?->supports('image/webp') === true) {
            return 'image/webp';
        }

        return in_array($mime, ['image/png', 'image/gif'], true) ? 'image/png' : 'image/jpeg';
    }

    public function find(StoredItem $item, int $size): ?string
    {
        return $this->files->read(self::AREA, $item->path, $this->name($item, $size));
    }

    public function make(StoredItem $item, int $size, TemporaryFile $picture, string $mime): string
    {
        $result = new TemporaryFile();
        $this->driver?->edit($picture->path, $mime, $result->path, $this->mimeFor($mime), new ImageEdit(maxWidth: $size, maxHeight: $size));
        $content = $result->content();
        $this->files->write(self::AREA, $item->path, $this->name($item, $size), $content);

        return $content;
    }

    public function forget(StoragePath $path): void
    {
        $this->files->delete(self::AREA, $path);
    }

    /** Changes with the file, so an old picture is never shown for a new one. */
    private function name(StoredItem $item, int $size): string
    {
        return sprintf('%d-%x-%x', $size, $item->modified, $item->size);
    }
}
