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

    public static function isAnimated(string $content, string $mime): bool
    {
        return match ($mime) {
            // Each frame starts with a graphic control block followed by an image or another extension.
            'image/gif' => preg_match_all('/\x00\x21\xF9\x04.{4}\x00[\x2C\x21]/s', $content) > 1,
            'image/webp' => str_contains(substr($content, 0, 64), 'ANIM'),
            default => false,
        };
    }
}
