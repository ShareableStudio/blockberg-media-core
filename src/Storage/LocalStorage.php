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

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Exception\NotFoundException;
use Blockberg\Media\Exception\StorageException;

/**
 * Files in a folder on this server.
 *
 * A symbolic link is never followed: what it points at may be outside the folder. It is not listed, and a path
 * through one does not exist.
 */
final class LocalStorage implements Storage
{
    private readonly string $root;

    /** So long after it was last written, the request that made a temporary file is gone. */
    private const ABANDONED_SECONDS = 86400;

    /** @var array<string, array{int, array<string, int>}> the names in a folder, with the time they were read for */
    private array $names = [];

    public function __construct(string $folder)
    {
        if ($folder === '') {
            throw new ConfigException('The media folder is empty. Give the full path of a folder.');
        }

        if (!is_dir($folder) && !@mkdir($folder, 0o755, true) && !is_dir($folder)) {
            throw new ConfigException(sprintf('The media folder "%s" does not exist and could not be created.', $folder));
        }

        $root = realpath($folder);
        if ($root === false || $root === DIRECTORY_SEPARATOR) {
            throw new ConfigException(sprintf('The media folder "%s" can\'t be used.', $folder));
        }

        $this->root = $root;
        ServerRules::protectUploads($root);
    }

    public function list(StoragePath $folder): array
    {
        $directory = $this->existing($folder);
        if (!is_dir($directory)) {
            throw new NotFoundException('The folder does not exist.');
        }

        $names = @scandir($directory, SCANDIR_SORT_NONE);
        if ($names === false) {
            throw new StorageException(sprintf('Could not read the folder "%s".', $directory));
        }

        $items = [];
        foreach ($names as $name) {
            $path = StoragePath::tryFrom($folder->isRoot() ? $name : $folder->value . '/' . $name);
            $item = $path === null || $path->isRoot() ? null : $this->describe($path, $directory . '/' . $name);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    public function info(StoragePath $path): ?StoredItem
    {
        $file = $this->locate($path);

        return $file === null ? null : $this->describe($path, $file);
    }

    public function isTaken(StoragePath $path): bool
    {
        clearstatcache();
        $folder = $path->isRoot() ? null : $this->locate($path->parent());
        if ($folder === null) {
            return $path->isRoot();
        }

        $place = $folder . '/' . $path->name();

        return file_exists($place) || is_link($place);
    }

    public function read(StoragePath $file)
    {
        $path = $this->existing($file);
        if (!is_file($path)) {
            throw new NotFoundException('The file does not exist.');
        }

        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new StorageException(sprintf('Could not open "%s".', $path));
        }

        return $stream;
    }

    public function write(StoragePath $file, $content, bool $replace = false): void
    {
        $target = $this->target($file);
        if ($replace && is_dir($target)) {
            throw new ConflictException('A folder with this name exists already.');
        }

        // Written beside the target first, so nobody ever sees half a file.
        $this->removeAbandoned(dirname($target));
        $temporary = dirname($target) . '/.upload-' . bin2hex(random_bytes(12));
        $reserved = false;

        try {
            $this->fill($temporary, $content);
            if (!$replace || !file_exists($target)) {
                $this->reserve($target);
                $reserved = true;
            }
            if (!@rename($temporary, $target)) {
                throw new StorageException(sprintf('Could not write "%s".', $target));
            }
            $reserved = false;
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
            if ($reserved) {
                @unlink($target);
            }
        }
    }

    public function move(StoragePath $from, StoragePath $to): void
    {
        $source = $this->existing($from);
        $this->refuseRoot($from);
        if ($to->isWithin($from) && !$to->equals($from) && is_dir($source)) {
            throw new InvalidPathException('A folder can\'t be moved into itself.');
        }

        $target = $this->target($to);
        // On a disk that ignores case, `cat.jpg` and `Cat.jpg` are the same file, and changing the case is fine.
        $sameFile = file_exists($target) && $from->equalsIgnoringCase($to)
            && fileinode($source) !== 0 && fileinode($source) === fileinode($target);

        if ($sameFile || is_dir($source)) {
            if (!$sameFile && (file_exists($target) || is_link($target))) {
                throw new ConflictException('Something with this name exists already.');
            }
        } else {
            $this->reserve($target);
        }

        if (!@rename($source, $target)) {
            if (!$sameFile && is_file($target)) {
                @unlink($target);
            }

            throw new StorageException(sprintf('Could not move "%s" to "%s".', $source, $target));
        }
    }

    public function copy(StoragePath $from, StoragePath $to): void
    {
        $source = $this->existing($from);
        $this->refuseRoot($from);
        if ($to->isWithin($from) && is_dir($source)) {
            throw new InvalidPathException('A folder can\'t be copied into itself.');
        }

        if (is_dir($source)) {
            $this->createFolder($to);
            foreach ($this->list($from) as $item) {
                $this->copy($item->path, $to->child($item->path->name()));
            }

            return;
        }

        $stream = $this->read($from);
        try {
            $this->write($to, $stream);
        } finally {
            fclose($stream);
        }
    }

    public function delete(StoragePath $path): void
    {
        $file = $this->existing($path);
        $this->refuseRoot($path);
        LocalFiles::delete($file);
    }

    public function createFolder(StoragePath $folder): void
    {
        $target = $this->target($folder);
        if (file_exists($target) || is_link($target)) {
            throw new ConflictException('Something with this name exists already.');
        }

        if (!@mkdir($target, 0o755)) {
            throw new StorageException(sprintf('Could not create the folder "%s".', $target));
        }
    }

    /**
     * The place on disk, or null when it does not exist or a link is on the way.
     *
     * The name has to be written as it is on the disk. Windows and macOS also open `private` as `Private` or
     * `PRIVAT~1`, but the permission was asked for the path as it was sent.
     */
    private function locate(StoragePath $path): ?string
    {
        $place = $this->root;
        if ($path->isRoot()) {
            return $place;
        }

        foreach (explode('/', $path->value) as $name) {
            $folder = $place;
            $place .= '/' . $name;
            if (is_link($place) || !file_exists($place) || !$this->isExactName($folder, $name)) {
                return null;
            }
        }

        return $place;
    }

    private function isExactName(string $folder, string $name): bool
    {
        $changed = (int) @filemtime($folder);
        [$readFor, $names] = $this->names[$folder] ?? [null, []];
        if ($readFor !== $changed || !isset($names[$name])) {
            $names = array_flip(@scandir($folder, SCANDIR_SORT_NONE) ?: []);
            // The time has whole seconds: a folder that changed just now may change again without showing it.
            if ($changed < time() - 1) {
                $this->names[$folder] = [$changed, $names];
            } else {
                unset($this->names[$folder]);
            }
        }

        return isset($names[$name]);
    }

    private function existing(StoragePath $path): string
    {
        clearstatcache();

        return $this->locate($path) ?? throw new NotFoundException('The file or folder does not exist.');
    }

    /** The place on disk of something new, in a folder that exists. */
    private function target(StoragePath $path): string
    {
        $this->refuseRoot($path);
        $folder = $this->existing($path->parent());
        if (!is_dir($folder)) {
            throw new NotFoundException('The folder does not exist.');
        }

        $target = $folder . '/' . $path->name();
        if (is_link($target)) {
            throw new ConflictException('Something with this name exists already.');
        }

        return $target;
    }

    private function refuseRoot(StoragePath $path): void
    {
        if ($path->isRoot()) {
            throw new InvalidPathException('This can\'t be done with the main folder.');
        }
    }

    /** What is left of requests that were killed while they wrote: nobody sees these files, and they may be large. */
    private function removeAbandoned(string $folder): void
    {
        foreach (@scandir($folder, SCANDIR_SORT_NONE) ?: [] as $name) {
            $file = $folder . '/' . $name;
            if (preg_match('/^\.upload-[0-9a-f]{24}$/D', $name) === 1 && !is_link($file) && is_file($file)
                && (int) @filemtime($file) < time() - self::ABANDONED_SECONDS) {
                // Another request may be faster.
                @unlink($file);
            }
        }
    }

    /** Creates the empty file, or fails when it exists: one step for the disk, so two requests can't both win. */
    private function reserve(string $target): void
    {
        $handle = @fopen($target, 'xb');
        if ($handle === false) {
            if (file_exists($target)) {
                throw new ConflictException('Something with this name exists already.');
            }

            throw new StorageException(sprintf('Could not create "%s".', $target));
        }

        fclose($handle);
    }

    /**
     * @param resource $content
     */
    private function fill(string $file, $content): void
    {
        $handle = @fopen($file, 'xb');
        if ($handle === false) {
            throw new StorageException(sprintf('Could not create "%s".', $file));
        }

        try {
            if (stream_copy_to_stream($content, $handle) === false || !fflush($handle)) {
                throw new StorageException(sprintf('Could not write "%s".', $file));
            }
        } finally {
            fclose($handle);
        }
    }

    private function describe(StoragePath $path, string $file): ?StoredItem
    {
        if (is_link($file) || (!is_file($file) && !is_dir($file))) {
            return null;
        }

        $isFolder = is_dir($file);

        return new StoredItem($path, $isFolder, $isFolder ? 0 : (int) filesize($file), (int) filemtime($file));
    }
}
