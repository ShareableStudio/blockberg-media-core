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

/**
 * What GD needs in memory for an edit. Running out would end the request without an answer, so it is known before.
 *
 * @internal
 */
final class GdMemory
{
    private const PAGE = 4096;

    /** PHP gives memory in steps; up to here they are smaller than a page. */
    private const SMALL = 3072;

    /** For what doesn't grow with the picture: palettes, buffers, and the gaps between the rows. */
    private const ROOM = 4 * 1024 * 1024;

    /** The most that is in memory at any time. The steps are those of {@see GdDriver::edit()}. */
    public static function needed(int $width, int $height, int $orientation, string $sourceMime, string $targetMime, ImageEdit $edit): int
    {
        $picture = self::picture($width, $height);
        $most = $picture + match ($sourceMime) {
            // Decoded as a whole before the picture is filled.
            'image/png' => $width * $height * 4,
            'image/gif' => self::rows($width, $height),
            default => 0,
        };

        foreach ([in_array($orientation, [5, 6, 7, 8], true) ? 90 : ($orientation > 2 ? 180 : 0), $edit->rotate] as $degrees) {
            if ($degrees === 0) {
                continue;
            }
            if ($degrees !== 180) {
                [$width, $height] = [$height, $width];
            }
            $turned = self::picture($width, $height);
            $most = max($most, $picture + $turned);
            $picture = $turned;
        }

        $box = $edit->crop ?? new Box(0, 0, $width, $height);
        [$newWidth, $newHeight] = $edit->finalSize($box->width, $box->height);
        if ($newWidth !== $width || $newHeight !== $height) {
            $result = self::picture($newWidth, $newHeight);
            $most = max($most, $picture + $result);
            $picture = $result;
        }

        $most = max($most, match ($targetMime) {
            // One large block. What the pictures before left free can't be used for it when a few rows still lie in between.
            'image/webp' => $most + $newWidth * $newHeight * 4,
            // See GdDriver::writeGif(): three pictures, and two more while GD chooses the colours, measured.
            'image/gif' => $picture * 3 + self::pages($newWidth * 4) * $newHeight * 2 + self::rows($newWidth, $newHeight),
            // On white for JPEG, and PNG is written from a copy.
            default => $picture * 2,
        });

        return (int) ($most * 1.03) + self::ROOM;
    }

    private static function picture(int $width, int $height): int
    {
        return self::rows($width * 4, $height);
    }

    /** Every row is a piece of memory of its own, and a place in a list. */
    private static function rows(int $bytes, int $height): int
    {
        $size = $bytes > self::SMALL ? self::pages($bytes) : (int) ceil($bytes * 1.25) + 8;

        return ($size + 8) * $height;
    }

    private static function pages(int $bytes): int
    {
        return (int) ceil($bytes / self::PAGE) * self::PAGE;
    }
}
