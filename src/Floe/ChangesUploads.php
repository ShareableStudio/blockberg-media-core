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

namespace Blockberg\Media\Floe;

use Blockberg\Media\Image\ImageDriver;

/**
 * Changes a new file before it is stored: makes a picture smaller, or writes it as another type.
 *
 * It runs for every upload, also one from a web address, after the name and the content were checked. What it gives
 * back is checked in the same way: name, type, content, size and pixels. With more than one such floe each gets what the
 * one before it made.
 */
interface ChangesUploads extends Floe
{
    /**
     * @param ImageDriver|null $images for changing pictures; null on a server without GD and Imagick
     *
     * @return ChangedUpload|null null to leave the file as it is
     */
    public function changeUpload(Upload $upload, ?ImageDriver $images): ?ChangedUpload;
}
