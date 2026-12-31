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

/** A part of a picture, in its own pixels. */
final class Box
{
    public function __construct(
        public readonly int $x,
        public readonly int $y,
        public readonly int $width,
        public readonly int $height,
    ) {
        if ($x < 0 || $y < 0 || $width < 1 || $height < 1) {
            throw new InvalidInputException('The part to keep makes no sense.');
        }
    }
}
