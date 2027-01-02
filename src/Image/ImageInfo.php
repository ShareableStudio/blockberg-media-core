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
 * Size and type of a picture, read from its header without decoding it.
 *
 * @internal
 */
final class ImageInfo
{
    /** Enough for a header behind large metadata. */
    public const HEADER_BYTES = 262144;

    private function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly string $mime,
    ) {
    }

    public static function fromString(string $content): ?self
    {
        $size = @getimagesizefromstring($content);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return new self($size[0], $size[1], $size['mime']);
    }

    public function pixels(): int
    {
        return $this->width * $this->height;
    }

    /** Turned by a quarter for the EXIF orientations 5 to 8: the size people see. */
    public function upright(int $orientation): self
    {
        return $orientation >= 5 ? new self($this->height, $this->width, $this->mime) : $this;
    }

    /**
     * How browsers turn the picture, 1 to 8, and so how the drivers do: what is saved has to be what was seen. They turn
     * a PNG only when it says so before the pixels, and a WebP never.
     */
    public static function shownOrientation(string $content, string $mime): int
    {
        if ($mime === 'image/png') {
            foreach (self::parts($content, $mime) as $name => $place) {
                if ($name === 'eXIf') {
                    return self::orientation($content, $mime);
                }
                if ($name === 'IDAT') {
                    break;
                }
            }
        }

        return $mime === 'image/jpeg' ? JpegMetadata::orientation($content) : 1;
    }

    /** The EXIF orientation, 1 to 8, as the file has it. */
    public static function orientation(string $content, string $mime): int
    {
        if ($mime === 'image/jpeg') {
            return JpegMetadata::orientation($content);
        }

        foreach (self::parts($content, $mime) as $name => [$offset, $length]) {
            if ($name === 'eXIf' || $name === 'EXIF') {
                $exif = substr($content, $offset, $length);

                // Some programs write the mark that belongs to JPEG here too.
                return JpegMetadata::orientationInTiff(str_starts_with($exif, "Exif\0\0") ? substr($exif, 6) : $exif);
            }
        }

        return 1;
    }

    public static function isAnimated(string $content, string $mime): bool
    {
        return match ($mime) {
            'image/gif' => self::hasTwoFrames($content),
            // A bit of the first part says so.
            'image/webp' => substr($content, 12, 4) === 'VP8X' && (ord($content[20] ?? "\0") & 2) !== 0,
            'image/png' => self::hasPart($content, $mime, 'acTL'),
            default => false,
        };
    }

    private static function hasPart(string $content, string $mime, string $wanted): bool
    {
        foreach (self::parts($content, $mime) as $name => $place) {
            if ($name === $wanted) {
                return true;
            }
        }

        return false;
    }

    /**
     * The parts of a PNG or WebP file.
     *
     * @return \Generator<string, array{int, int}> name => where its data starts, and how long it is
     */
    public static function parts(string $content, string $mime): \Generator
    {
        $isPng = $mime === 'image/png';
        if (!$isPng && $mime !== 'image/webp') {
            return;
        }

        $size = strlen($content);
        for ($position = $isPng ? 8 : 12; $position + 8 <= $size; $position = $next) {
            if ($isPng) {
                $length = unpack('N', $content, $position)[1];
                $name = substr($content, $position + 4, 4);
                // A checksum follows.
                $next = $position + 12 + $length;
            } else {
                $name = substr($content, $position, 4);
                $length = unpack('V', $content, $position + 4)[1];
                $next = $position + 8 + $length + $length % 2;
            }

            yield $name => [$position + 8, $length];
        }
    }

    /** Walks the blocks of a GIF. One that is damaged is read as far as it makes sense. */
    private static function hasTwoFrames(string $gif): bool
    {
        $size = strlen($gif);
        $position = 13 + self::paletteBytes($gif, 10);
        $frames = 0;
        while ($position < $size) {
            $block = $gif[$position];
            if ($block === ';') {
                return false;
            }
            if ($block !== ',' && $block !== '!') {
                // Programs skip what they don't know.
                $position++;

                continue;
            }

            if ($block === ',') {
                if (++$frames > 1) {
                    return true;
                }
                // Place and size, perhaps a palette, and a byte for the compression.
                $position += 11 + self::paletteBytes($gif, $position + 9);
            } else {
                $position += 2;
            }
            // Pieces with their length in front; the last one is empty.
            while ($position < $size && $gif[$position] !== "\0") {
                $position += ord($gif[$position]) + 1;
            }
            $position++;
        }

        return false;
    }

    private static function paletteBytes(string $gif, int $flagsAt): int
    {
        $flags = ord($gif[$flagsAt] ?? "\0");

        return ($flags & 0x80) === 0 ? 0 : 3 << (($flags & 7) + 1);
    }
}
