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

final class FileUploaded
{
    public function __construct(
        public readonly MediaFile $file,
    ) {
    }
}
