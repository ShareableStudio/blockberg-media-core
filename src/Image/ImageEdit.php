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

use Blockberg\Media\Exception\InvalidInputException;

/**
 * What to do with a picture, in this order: turn it upright, rotate, mirror, crop, make it smaller.
 *
 * The box is measured on the picture after it was rotated and mirrored: what a person sees when choosing it.
 */
final class ImageEdit
{
    /**
     * @param int      $rotate    clockwise: 0, 90, 180 or 270
     * @param int|null $maxWidth  the result fits in it and keeps its shape; a picture is never made larger
     * @param int|null $maxHeight
     */
    public function __construct(
        public readonly int $rotate = 0,
        public readonly bool $flipHorizontal = false,
        public readonly bool $flipVertical = false,
        public readonly ?Box $crop = null,
        public readonly ?int $maxWidth = null,
        public readonly ?int $maxHeight = null,
    ) {
        if (!in_array($rotate, [0, 90, 180, 270], true)) {
            throw new InvalidInputException('A picture turns by 0, 90, 180 or 270 degrees.');
        }

        if (($maxWidth ?? 1) < 1 || ($maxHeight ?? 1) < 1) {
            throw new InvalidInputException('A picture needs a width and a height of at least 1.');
        }
    }

    public function changesNothing(): bool
    {
        return $this->rotate === 0 && !$this->flipHorizontal && !$this->flipVertical && $this->crop === null
            && $this->maxWidth === null && $this->maxHeight === null;
    }

    /**
     * @return array{int, int}
     */
    public function finalSize(int $width, int $height): array
    {
        $scale = min(1, ($this->maxWidth ?? $width) / $width, ($this->maxHeight ?? $height) / $height);

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }
}
