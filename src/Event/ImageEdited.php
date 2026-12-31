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

namespace Blockberg\Media\Event;

use Blockberg\Media\Library\MediaFile;
use Blockberg\Media\Storage\StoragePath;

final class ImageEdited
{
    /**
     * @param StoragePath $source the picture that was edited; another path than the file's when saved as a copy
     */
    public function __construct(
        public readonly StoragePath $source,
        public readonly MediaFile $file,
    ) {
    }
}
