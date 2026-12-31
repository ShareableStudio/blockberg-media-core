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

/** Changes pictures. The size in pixels was checked before a driver sees the file. */
interface ImageDriver
{
    /** Whether it can read and write this MIME type. */
    public function supports(string $mime): bool;

    /**
     * Reads $source, applies the edit and writes $target as $targetMime, without metadata.
     *
     * @throws ImageException
     * @throws FileTooLargeException when there is not enough memory for the picture
     */
    public function edit(string $source, string $sourceMime, string $target, string $targetMime, ImageEdit $edit): void;
}
