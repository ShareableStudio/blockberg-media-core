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
 * The colour profile of a JPEG or PNG. GD leaves it out, and the photos of many phones look dull without it.
 *
 * @internal
 */
final class ColourProfile
{
    /** As it stands in the file; empty when there is none that fits what GD writes, which is always RGB. */
    public static function of(string $content, string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => JpegMetadata::rgbProfile($content),
            'image/png' => self::ofPng($content),
            default => '',
        };
    }

    /** The file with the profile, which has to come from a file of the same type. */
    public static function put(string $content, string $mime, string $profile): string
    {
        // Behind the first part: JFIF in a JPEG, and the size in a PNG.
        $position = match (true) {
            $mime === 'image/png' => 33,
            substr($content, 2, 2) === "\xFF\xE0" => 4 + unpack('n', $content, 4)[1],
            default => 2,
        };

        return substr($content, 0, $position) . $profile . substr($content, $position);
    }

    private static function ofPng(string $png): string
    {
        // Bit 2 of the colour type: with colours, not grey.
        if ((ord($png[25] ?? "\0") & 2) === 0) {
            return '';
        }

        foreach (ImageInfo::parts($png, 'image/png') as $name => [$offset, $length]) {
            if ($name === 'iCCP') {
                // With its length and name in front, and the checksum behind.
                return substr($png, $offset - 8, $length + 12);
            }
            if ($name === 'IDAT') {
                break;
            }
        }

        return '';
    }
}
