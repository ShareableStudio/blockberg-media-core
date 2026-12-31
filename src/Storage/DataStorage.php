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

namespace Blockberg\Media\Storage;

/**
 * Where the library keeps its own data: thumbnails, alt texts and captions. Nobody else may be able to read it.
 *
 * Data belongs to a path of the library, a file or a folder, and is kept apart by area. A path given to delete(),
 * move() and copy() stands for everything below it too. Every method may throw a StorageException.
 */
interface DataStorage
{
    /** Null when there is none. */
    public function read(string $area, StoragePath $path, string $name): ?string;

    /**
     * The same for many paths, all in one go where that is faster.
     *
     * @param list<StoragePath> $paths
     *
     * @return array<string, string> by path; without the ones that have none
     */
    public function readMany(string $area, array $paths, string $name): array;

    /** Replaces what is there. Nobody ever reads half of it. */
    public function write(string $area, StoragePath $path, string $name, string $content): void;

    /** Nothing happens when there is none. */
    public function delete(string $area, StoragePath $path): void;

    /** Replaces what is at the new path. Nothing happens when there is nothing to move. */
    public function move(string $area, StoragePath $from, StoragePath $to): void;

    /** Data with the same name at the new path is replaced, other data there stays. */
    public function copy(string $area, StoragePath $from, StoragePath $to): void;
}
