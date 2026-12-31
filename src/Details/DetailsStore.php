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

namespace Blockberg\Media\Details;

use Blockberg\Media\Storage\StoragePath;

/**
 * Keeps alt texts and captions. A path given to move(), copy() and delete() may be a folder, which then stands for
 * everything in it.
 */
interface DetailsStore
{
    public function get(StoragePath $file): Details;

    public function set(StoragePath $file, Details $details): void;

    public function move(StoragePath $from, StoragePath $to): void;

    public function copy(StoragePath $from, StoragePath $to): void;

    public function delete(StoragePath $path): void;
}
