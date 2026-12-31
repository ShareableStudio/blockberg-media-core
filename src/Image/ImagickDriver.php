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

use Blockberg\Media\Exception\ImageException;

final class ImagickDriver implements ImageDriver
{
    /** Not AVIF, for the reason given in GdDriver. */
    private const FORMATS = [
        'image/jpeg' => 'JPEG',
        'image/png' => 'PNG',
        'image/gif' => 'GIF',
        'image/webp' => 'WEBP',
    ];

    private const LIMITED = [\Imagick::RESOURCETYPE_MEMORY, \Imagick::RESOURCETYPE_MAP, \Imagick::RESOURCETYPE_AREA, \Imagick::RESOURCETYPE_DISK];

    /** What ImageMagick keeps for a picture of a moving WebP besides its pixels: about 45 KB, measured. */
    private const BYTES_PER_FRAME = 64 * 1024;

    public static function isAvailable(): bool
    {
        return extension_loaded('imagick');
    }

    public function supports(string $mime): bool
    {
        return isset(self::FORMATS[$mime]) && self::isAvailable() && \Imagick::queryFormats(self::FORMATS[$mime]) !== [];
    }

    public function edit(string $source, string $sourceMime, string $target, string $targetMime, ImageEdit $edit): void
    {
        if (!$this->supports($sourceMime) || !$this->supports($targetMime)) {
            throw new ImageException('This kind of picture can\'t be changed on this server.');
        }

        $limits = $this->limitMemory($source, $sourceMime);
        $image = new \Imagick();
        try {
            // The format is named, so ImageMagick never guesses it and never starts one of its helper programs.
            $image->readImage(self::FORMATS[$sourceMime] . ':' . $source . '[0]');
            $this->apply($image, $sourceMime === 'image/jpeg' ? JpegMetadata::orientation((string) file_get_contents($source)) : 1, $edit);

            if ($targetMime === 'image/jpeg') {
                $image->setImageBackgroundColor('white');
                $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            }

            $profiles = $image->getImageProfiles('icc');
            $image->stripImage();
            if (isset($profiles['icc'])) {
                $image->profileImage('icc', $profiles['icc']);
            }

            $image->setImageFormat(self::FORMATS[$targetMime]);
            $image->setImageCompressionQuality($targetMime === 'image/png' ? 95 : 84);
            $image->writeImage(self::FORMATS[$targetMime] . ':' . $target);
        } catch (\ImagickException $error) {
            throw new ImageException('The picture can\'t be read or changed.', 0, $error);
        } finally {
            $image->clear();
            foreach ($limits as $resource => $limit) {
                \Imagick::setResourceLimit($resource, $limit);
            }
        }
    }

    /**
     * Gives ImageMagick what a picture of the stated size needs, and no more: a GIF can hold a larger picture than it
     * says. PHP's `memory_limit` doesn't count here.
     *
     * ImageMagick 7 reads all pictures of a moving WebP, not only the first, and some of what it keeps for each counts
     * for no limit. So a file with more of them than fit is refused before it is read.
     *
     * @return array<int, int> the limits before
     */
    private function limitMemory(string $source, string $mime): array
    {
        $size = @getimagesize($source);
        if ($size === false) {
            throw new ImageException('The picture can\'t be read.');
        }

        // 16 bytes for a pixel, and room for the picture, a turned one and the result.
        $memory = $size[0] * $size[1] * 16 * 3 + 64 * 1024 * 1024;
        $most = intdiv($memory, $size[0] * $size[1] * 16 + self::BYTES_PER_FRAME);
        if ($mime === 'image/webp' && $this->hasMoreFrames($source, $most)) {
            throw new ImageException('This moving picture has too many pictures in it.');
        }

        $before = [];
        foreach (self::LIMITED as $resource) {
            $limit = \Imagick::getResourceLimit($resource);
            // "No limit" comes as a number too large for an int.
            $before[$resource] = $limit >= PHP_INT_MAX ? PHP_INT_MAX : (int) $limit;
            \Imagick::setResourceLimit($resource, $resource === \Imagick::RESOURCETYPE_DISK ? 0 : min($memory, $before[$resource]));
        }

        return $before;
    }

    /** Whether a moving WebP has more pictures than this. Reads the headers of its parts only. */
    private function hasMoreFrames(string $source, int $most): bool
    {
        $file = fopen($source, 'rb');
        if ($file === false) {
            throw new ImageException('The picture can\'t be read.');
        }

        try {
            // "RIFF", the size and "WEBP", then parts: a name of four letters, the size and as many bytes, made even.
            fseek($file, 12);
            $frames = 0;
            while (strlen($header = (string) fread($file, 8)) === 8) {
                if (str_starts_with($header, 'ANMF') && ++$frames > $most) {
                    return true;
                }
                $length = unpack('V', $header, 4)[1];
                fseek($file, $length + $length % 2, SEEK_CUR);
            }

            return false;
        } finally {
            fclose($file);
        }
    }

    private function apply(\Imagick $image, int $orientation, ImageEdit $edit): void
    {
        $this->rotate($image, match ($orientation) {
            3, 4 => 180,
            5, 6 => 90,
            7, 8 => 270,
            default => 0,
        });
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            $image->flopImage();
        }
        $image->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);

        $this->rotate($image, $edit->rotate);
        if ($edit->flipHorizontal) {
            $image->flopImage();
        }
        if ($edit->flipVertical) {
            $image->flipImage();
        }

        $box = $edit->crop;
        if ($box !== null) {
            if ($box->x + $box->width > $image->getImageWidth() || $box->y + $box->height > $image->getImageHeight()) {
                throw new ImageException('The part to keep is outside the picture.');
            }
            $image->cropImage($box->width, $box->height, $box->x, $box->y);
            $image->setImagePage(0, 0, 0, 0);
        }

        [$width, $height] = $edit->finalSize($image->getImageWidth(), $image->getImageHeight());
        if ($width !== $image->getImageWidth() || $height !== $image->getImageHeight()) {
            $image->resizeImage($width, $height, \Imagick::FILTER_LANCZOS, 1);
        }
    }

    private function rotate(\Imagick $image, int $degrees): void
    {
        if ($degrees !== 0) {
            $image->rotateImage('none', $degrees);
            $image->setImagePage(0, 0, 0, 0);
        }
    }
}
