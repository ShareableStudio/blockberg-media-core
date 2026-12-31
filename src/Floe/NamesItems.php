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

/**
 * Writes the names of new files and folders: on upload, for a new folder, and when renaming.
 *
 * With more than one such floe each gets the name the one before it wrote. The name is checked afterwards like any
 * other, so a floe can't store a file of a type that is not allowed. It runs before the permission is checked: work
 * with the name only, and read or change nothing else.
 */
interface NamesItems extends Floe
{
    /**
     * @param string $name with its extension, which has to stay
     */
    public function fileName(string $name): string;

    public function folderName(string $name): string;
}
