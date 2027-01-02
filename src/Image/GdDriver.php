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

use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\ImageException;

final class GdDriver implements ImageDriver
{
    public static function isAvailable(): bool
    {
        return extension_loaded('gd');
    }

    /** Not AVIF: its header can name another size than the one that is decoded, so the size can't be limited. */
    public function supports(string $mime): bool
    {
        $format = match ($mime) {
            'image/jpeg' => IMG_JPG,
            'image/png' => IMG_PNG,
            'image/gif' => IMG_GIF,
            'image/webp' => IMG_WEBP,
            default => 0,
        };

        return $format !== 0 && self::isAvailable() && (imagetypes() & $format) !== 0;
    }

    public function edit(string $source, string $sourceMime, string $target, string $targetMime, ImageEdit $edit): void
    {
        if (!$this->supports($sourceMime) || !$this->supports($targetMime)) {
            throw new ImageException('This kind of picture can\'t be changed on this server.');
        }

        $content = (string) file_get_contents($source);
        $orientation = ImageInfo::shownOrientation($content, $sourceMime);
        $profile = $sourceMime === $targetMime ? ColourProfile::of($content, $sourceMime) : '';
        unset($content);

        $size = @getimagesize($source);
        if ($size === false) {
            throw new ImageException('The picture can\'t be read.');
        }
        $this->checkMemory(GdMemory::needed($size[0], $size[1], $orientation, $sourceMime, $targetMime, $edit));

        $image = $this->turnUpright($this->load($source, $sourceMime), $orientation);
        $image = $this->rotate($image, $edit->rotate);
        $this->flip($image, $edit->flipHorizontal, $edit->flipVertical);
        $image = $this->cropAndResize($image, $edit);

        $written = match ($targetMime) {
            'image/jpeg' => imagejpeg($this->onWhite($image), $target, 85),
            'image/png' => imagepng($image, $target),
            'image/gif' => $this->writeGif($image, $target),
            'image/webp' => imagewebp($image, $target, 82),
            default => false,
        };

        unset($image);
        if ($written && $profile !== '') {
            $result = ColourProfile::put((string) file_get_contents($target), $targetMime, $profile);
            $written = file_put_contents($target, $result) === strlen($result);
        }
        if (!$written) {
            throw new ImageException('The picture could not be saved.');
        }
    }

    private function load(string $file, string $mime): \GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file),
            'image/png' => @imagecreatefrompng($file),
            'image/gif' => @imagecreatefromgif($file),
            'image/webp' => @imagecreatefromwebp($file),
            default => false,
        };
        if ($image === false) {
            throw new ImageException('The picture can\'t be read.');
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private function turnUpright(\GdImage $image, int $orientation): \GdImage
    {
        $image = $this->rotate($image, match ($orientation) {
            3, 4 => 180,
            5, 6 => 90,
            7, 8 => 270,
            default => 0,
        });
        $this->flip($image, in_array($orientation, [2, 4, 5, 7], true), false);

        return $image;
    }

    private function rotate(\GdImage $image, int $degrees): \GdImage
    {
        if ($degrees === 0) {
            return $image;
        }

        // GD turns the other way.
        $turned = imagerotate($image, 360 - $degrees, 0);
        if ($turned === false) {
            throw new ImageException('The picture could not be turned.');
        }
        imagealphablending($turned, false);
        imagesavealpha($turned, true);

        return $turned;
    }

    private function flip(\GdImage $image, bool $horizontal, bool $vertical): void
    {
        if ($horizontal) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        if ($vertical) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
    }

    private function cropAndResize(\GdImage $image, ImageEdit $edit): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $box = $edit->crop ?? new Box(0, 0, $width, $height);
        if ($box->x + $box->width > $width || $box->y + $box->height > $height) {
            throw new ImageException('The part to keep is outside the picture.');
        }

        [$newWidth, $newHeight] = $edit->finalSize($box->width, $box->height);
        if ($newWidth === $width && $newHeight === $height) {
            return $image;
        }

        $result = $this->blank($newWidth, $newHeight);
        imagecopyresampled($result, $image, 0, 0, $box->x, $box->y, $newWidth, $newHeight, $box->width, $box->height);

        return $result;
    }

    /**
     * GD writes a transparent GIF as an opaque, black one. So one of the 256 colours is set aside for the pixels that are
     * at least half transparent.
     */
    private function writeGif(\GdImage $image, string $target): bool
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $result = null;
        $clear = 0;
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (imagecolorat($image, $x, $y) >> 24 < 64) {
                    continue;
                }
                if ($result === null) {
                    $opaque = $this->onWhite($image);
                    $result = $this->onWhite($image);
                    imagetruecolortopalette($result, true, 255);
                    // Choosing the colours rounds them; this puts back what they were.
                    imagecolormatch($opaque, $result);
                    unset($opaque);
                    $clear = (int) imagecolorallocate($result, 0, 0, 0);
                    imagecolortransparent($result, $clear);
                }
                imagesetpixel($result, $x, $y, $clear);
            }
        }

        return imagegif($result ?? $image, $target);
    }

    /** JPEG has no transparency; without this it would turn black. */
    private function onWhite(\GdImage $image): \GdImage
    {
        $result = $this->blank(imagesx($image), imagesy($image));
        // Not imagefill(), which needs as much memory again.
        imagefilledrectangle($result, 0, 0, imagesx($image) - 1, imagesy($image) - 1, (int) imagecolorallocate($result, 255, 255, 255));
        imagealphablending($result, true);
        imagecopy($result, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $result;
    }

    private function blank(int $width, int $height): \GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        if ($image === false) {
            throw new ImageException('The picture could not be created.');
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private function checkMemory(int $needed): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        // The limit counts what PHP took from the system, which is more than what is in use.
        gc_mem_caches();
        if ($limit > 0 && memory_get_usage(true) + $needed > $limit) {
            throw new FileTooLargeException('The picture is too large for the memory of this server.');
        }
    }
}
