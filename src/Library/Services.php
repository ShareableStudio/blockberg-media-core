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

namespace Blockberg\Media\Library;

use Blockberg\Media\Access\Access;
use Blockberg\Media\Access\Permission;
use Blockberg\Media\Config;
use Blockberg\Media\Details\DetailsStore;
use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\ImageException;
use Blockberg\Media\Exception\NotFoundException;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Image\ImageInfo;
use Blockberg\Media\Image\JpegMetadata;
use Blockberg\Media\Image\Thumbnails;
use Blockberg\Media\Security\FileTypeGuard;
use Blockberg\Media\Security\UrlDownload;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;
use Blockberg\Media\Storage\TemporaryFile;

/**
 * What the actions work with.
 *
 * @internal
 */
final class Services
{
    public readonly Names $names;

    public function __construct(
        public readonly Config $config,
        public readonly Storage $storage,
        public readonly DetailsStore $details,
        public readonly FileTypeGuard $types,
        public readonly UrlDownload $download,
        public readonly ?ImageDriver $images,
        public readonly Thumbnails $thumbnails,
        private readonly Access $access,
    ) {
        $this->names = new Names($config->floes);
    }

    /** For what is shown in a list. Whether an action may run is decided by the ActionRunner alone. */
    public function isAllowed(Permission $permission, StoragePath $path): bool
    {
        return $this->access->allows($permission, $path);
    }

    /**
     * A folder, or a file of an allowed type. Anything else that lies in the folder is not part of the library.
     *
     * @throws NotFoundException
     */
    public function item(StoragePath $path): StoredItem
    {
        $item = $this->storage->info($path);
        if ($item === null || (!$item->isFolder && $this->types->typeOf($path) === null)) {
            throw new NotFoundException('The file or folder does not exist.');
        }

        return $item;
    }

    /**
     * @throws NotFoundException
     */
    public function storedFile(StoragePath $path): StoredItem
    {
        $item = $this->item($path);
        if ($item->isFolder) {
            throw new NotFoundException('This is a folder, not a file.');
        }

        return $item;
    }

    public function describe(StoredItem $item): MediaFile
    {
        $type = $this->types->typeOf($item->path) ?? throw new NotFoundException('The file does not exist.');
        $details = $this->details->get($item->path);
        $size = null;

        if ($type->isRaster()) {
            $stream = $this->storage->read($item->path);
            try {
                $header = (string) stream_get_contents($stream, ImageInfo::HEADER_BYTES);
            } finally {
                fclose($stream);
            }
            $size = ImageInfo::fromString($header)
                ?->upright($type->mime === 'image/jpeg' ? JpegMetadata::orientation($header) : 1);
        }

        return new MediaFile(
            $item->path,
            $this->config->url . '/' . implode('/', array_map('rawurlencode', explode('/', $item->path->value))),
            $type->mime,
            $type->kind,
            $item->size,
            $item->modified,
            $details->alt,
            $details->caption,
            $size?->width,
            $size?->height,
        );
    }

    public function describePath(StoragePath $path): MediaFile
    {
        return $this->describe($this->storedFile($path));
    }

    /**
     * A copy of the picture to work on, after checking that it can be worked on.
     *
     * @return array{TemporaryFile, string} the file and its MIME type
     *
     * @throws ImageException
     * @throws FileTooLargeException
     */
    public function picture(StoragePath $path): array
    {
        $this->storedFile($path);
        $type = $this->types->typeOf($path);
        if ($type === null || !$type->isRaster()) {
            throw new ImageException('This is not a picture that can be changed.');
        }
        if ($this->images === null || !$this->images->supports($type->mime)) {
            throw new ImageException('This server can\'t work with this kind of picture. It needs GD or Imagick.');
        }

        $stream = $this->storage->read($path);
        try {
            $file = TemporaryFile::fromStream($stream);
        } finally {
            fclose($stream);
        }

        // Also for a file that came into the folder in another way than through this library.
        $info = ImageInfo::fromString($file->content());
        if ($info === null || $info->mime !== $type->mime) {
            throw new ImageException('The picture can\'t be read.');
        }
        if ($info->pixels() > $this->config->maxPixels) {
            throw new FileTooLargeException('The picture has too many pixels.');
        }

        return [$file, $type->mime];
    }

    public function isTaken(StoragePath $path): bool
    {
        return $this->storage->isTaken($path);
    }

    public function dispatch(object $event): void
    {
        $this->config->events?->dispatch($event);
    }
}
