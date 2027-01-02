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

/**
 * Reads and removes what a camera writes beside the picture.
 *
 * @internal
 */
final class JpegMetadata
{
    /**
     * The file without EXIF, XMP, IPTC and comments, so without the place it was taken at. The pixels are not
     * touched. Kept: the colour profile, and the orientation, without which the picture would lie on its side.
     *
     * @throws ImageException
     */
    public static function clean(string $jpeg): string
    {
        $orientation = self::orientation($jpeg);
        $output = "\xFF\xD8";
        $exifWritten = $orientation === 1;

        foreach (self::segments($jpeg) as [$marker, $segment]) {
            $isJfif = $marker === 0xE0;
            if (!$exifWritten && !$isJfif) {
                $output .= self::orientationSegment($orientation);
                $exifWritten = true;
            }

            // APP0 is JFIF, APP14 says how the colours are stored; of APP2 only the colour profile is wanted.
            $isMetadata = ($marker >= 0xE1 && $marker <= 0xEF) || $marker === 0xFE;
            $isWanted = $marker === 0xEE || ($marker === 0xE2 && substr($segment, 4, 12) === "ICC_PROFILE\0");
            if (!$isMetadata || $isWanted) {
                $output .= $segment;
            }
        }

        return $output . "\xFF\xD9";
    }

    /** The EXIF orientation, 1 to 8; 1 (upright) when there is none. */
    public static function orientation(string $jpeg): int
    {
        try {
            foreach (self::segments($jpeg) as [$marker, $segment]) {
                if ($marker === 0xE1 && substr($segment, 4, 6) === "Exif\0\0") {
                    return self::orientationInTiff(substr($segment, 10));
                }
                if ($marker === 0xDA) {
                    break;
                }
            }
        } catch (ImageException) {
            // Damaged behind the header: whether that matters is for the caller, which reads the picture itself.
        }

        return 1;
    }

    /** The segments with the colour profile, when it is one for RGB. */
    public static function rgbProfile(string $jpeg): string
    {
        $profile = '';
        try {
            foreach (self::segments($jpeg) as [$marker, $segment]) {
                if ($marker === 0xE2 && substr($segment, 4, 12) === "ICC_PROFILE\0") {
                    // The first one holds the header, which names the colours.
                    if ($profile === '' && substr($segment, 34, 4) !== 'RGB ') {
                        return '';
                    }
                    $profile .= $segment;
                }
                if ($marker === 0xDA) {
                    break;
                }
            }
        } catch (ImageException) {
            // Damaged behind the header, as in orientation().
        }

        return $profile;
    }

    /**
     * The parts of the file between its start and end marker. A part with pixels includes the pixels. Anything after
     * the end marker is left out: phones put more pictures there, with metadata of their own.
     *
     * @return \Generator<int, array{int, string}>
     */
    private static function segments(string $jpeg): \Generator
    {
        if (!str_starts_with($jpeg, "\xFF\xD8")) {
            throw new ImageException('This is not a JPEG picture.');
        }

        $length = strlen($jpeg);
        $position = 2;

        while ($position + 4 <= $length || substr($jpeg, $position, 2) === "\xFF\xD9") {
            if ($jpeg[$position] !== "\xFF") {
                break;
            }
            // Any number of FF may stand before a marker.
            if ($jpeg[$position + 1] === "\xFF") {
                $position++;

                continue;
            }

            $marker = ord($jpeg[$position + 1]);
            if ($marker === 0xD9) {
                return;
            }
            // These have no length. PHP reads one all the same and skips what follows, where the program that draws
            // the picture finds another one, of any size.
            if ($marker < 0xC0 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                break;
            }

            $end = $position + 2 + self::number($jpeg, $position + 2, 2, false);
            if ($end < $position + 4 || $end > $length) {
                break;
            }
            if ($marker === 0xDA) {
                $end = self::endOfPixels($jpeg, $end);
            }

            yield [$marker, substr($jpeg, $position, $end - $position)];
            $position = $end;

            // Cut off in the pixels: viewers show what is there, so it is kept.
            if ($marker === 0xDA && $position >= $length) {
                return;
            }
        }

        throw new ImageException('The JPEG picture is damaged.');
    }

    private static function endOfPixels(string $jpeg, int $position): int
    {
        $length = strlen($jpeg);
        while (($position = strpos($jpeg, "\xFF", $position)) !== false && $position + 1 < $length) {
            $next = ord($jpeg[$position + 1]);
            // FF00 is a pixel value, D0 to D7 are restart marks between pixels.
            if ($next !== 0x00 && $next !== 0xFF && ($next < 0xD0 || $next > 0xD7)) {
                return $position;
            }
            $position += $next === 0xFF ? 1 : 2;
        }

        return $length;
    }

    /** Also for the EXIF data in other files, see {@see ImageInfo::orientation()}. */
    public static function orientationInTiff(string $tiff): int
    {
        $little = str_starts_with($tiff, 'II');
        if (strlen($tiff) < 14 || (!$little && !str_starts_with($tiff, 'MM'))) {
            return 1;
        }

        $directory = self::number($tiff, 4, 4, $little);
        if ($directory + 2 > strlen($tiff)) {
            return 1;
        }

        $entries = self::number($tiff, $directory, 2, $little);
        for ($index = 0; $index < $entries; $index++) {
            $entry = $directory + 2 + $index * 12;
            if ($entry + 12 > strlen($tiff)) {
                break;
            }
            if (self::number($tiff, $entry, 2, $little) === 0x0112) {
                $value = self::number($tiff, $entry + 8, 2, $little);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    private static function orientationSegment(int $orientation): string
    {
        $tiff = "MM\0\x2A" . pack('N', 8) . pack('n', 1) . pack('nnNnn', 0x0112, 3, 1, $orientation, 0) . pack('N', 0);
        $content = "Exif\0\0" . $tiff;

        return "\xFF\xE1" . pack('n', strlen($content) + 2) . $content;
    }

    private static function number(string $bytes, int $offset, int $size, bool $little): int
    {
        $part = substr($bytes, $offset, $size);
        if (strlen($part) < $size) {
            return 0;
        }

        return (int) hexdec(bin2hex($little ? strrev($part) : $part));
    }
}
