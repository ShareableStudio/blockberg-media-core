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

namespace Blockberg\Media\Floe;

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\ImageException;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Image\ImageInfo;
use Blockberg\Media\Storage\TemporaryFile;

/**
 * Makes large pictures smaller on upload, so that they fit in a box and keep their shape: `new ResizeImages(1600, 1200)`.
 *
 * Moving pictures, SVG, AVIF, everything this server can't change, and pictures that would need more bytes are stored as
 * they are.
 */
final class ResizeImages implements ChangesUploads
{
    /** The size as people see it, also for a photo that lies on its side in the file. */
    public function __construct(
        private readonly int $maxWidth,
        private readonly int $maxHeight,
    ) {
        if ($maxWidth < 1 || $maxHeight < 1) {
            throw new ConfigException('ResizeImages needs a width and a height of at least 1.');
        }
    }

    public function changeUpload(Upload $upload, ?ImageDriver $images): ?ChangedUpload
    {
        if ($images === null || $upload->mime === 'image/svg+xml' || !$images->supports($upload->mime)) {
            return null;
        }

        $content = (string) file_get_contents($upload->path);
        $orientation = ImageInfo::orientation($content, $upload->mime);
        // Turned by some programs, but not by browsers and the drivers, which leave out what says how to turn it.
        if ($orientation !== ImageInfo::shownOrientation($content, $upload->mime)) {
            return null;
        }

        $size = ImageInfo::fromString($content)?->upright($orientation);
        if ($size === null || ($size->width <= $this->maxWidth && $size->height <= $this->maxHeight)
            || ImageInfo::isAnimated($content, $upload->mime)) {
            return null;
        }
        $bytes = strlen($content);
        unset($content);

        $result = new TemporaryFile();
        try {
            $images->edit($upload->path, $upload->mime, $result->path, $upload->mime, new ImageEdit(maxWidth: $this->maxWidth, maxHeight: $this->maxHeight));
        } catch (ImageException | FileTooLargeException) {
            // Damaged, or too large for the memory: a large picture in the library is better than none.
            return null;
        }

        // A drawing with few colours can need more bytes when it is smaller.
        return $result->size() < $bytes ? new ChangedUpload($result->content()) : null;
    }
}
