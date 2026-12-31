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

use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\NotFoundException;
use Blockberg\Media\Exception\StorageException;

/**
 * Where the files are. Every method may throw a StorageException.
 *
 * Nothing replaces an existing file unless it is asked to. The main folder itself can't be written, moved, copied,
 * deleted or created, nor a folder be put into itself: these throw an InvalidPathException.
 */
interface Storage
{
    /**
     * What is directly in the folder, in no particular order.
     *
     * @return list<StoredItem>
     *
     * @throws NotFoundException
     * @throws StorageException
     */
    public function list(StoragePath $folder): array;

    /** Null when there is nothing with exactly this name: `Cat.jpg` is not `cat.jpg`, also on a disk that ignores case. */
    public function info(StoragePath $path): ?StoredItem;

    /** Whether something new can't have this name. On a disk that ignores case, `cat.jpg` takes `Cat.jpg` too. */
    public function isTaken(StoragePath $path): bool;

    /**
     * @return resource
     *
     * @throws NotFoundException
     */
    public function read(StoragePath $file);

    /**
     * @param resource $content
     *
     * @throws ConflictException when the file exists and $replace is false
     * @throws NotFoundException when the folder does not exist
     */
    public function write(StoragePath $file, $content, bool $replace = false): void;

    /**
     * @throws ConflictException
     * @throws NotFoundException
     */
    public function move(StoragePath $from, StoragePath $to): void;

    /**
     * @throws ConflictException
     * @throws NotFoundException
     */
    public function copy(StoragePath $from, StoragePath $to): void;

    /**
     * Deletes the file, or the folder with everything in it.
     *
     * @throws NotFoundException
     */
    public function delete(StoragePath $path): void;

    /**
     * @throws ConflictException
     * @throws NotFoundException when the folder it goes in does not exist
     */
    public function createFolder(StoragePath $folder): void;
}
