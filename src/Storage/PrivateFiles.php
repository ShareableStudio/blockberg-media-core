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
use Blockberg\Media\Exception\StorageException;

/**
 * The library's own data in a folder on this server.
 *
 * What belongs to `images/cat.jpg` is kept below a folder of the same path, so a whole folder moves in one step.
 *
 * @internal
 */
final class PrivateFiles implements DataStorage
{
    private ?string $root = null;

    public function __construct(
        private readonly string $folder,
    ) {
    }

    public function read(string $area, StoragePath $path, string $name): ?string
    {
        // Reading creates nothing, not even the folder itself.
        if (!is_dir($this->folder)) {
            return null;
        }

        $file = $this->place($area, $path) . '/.' . $name;
        if (!is_file($file)) {
            return null;
        }

        $content = @file_get_contents($file);
        if ($content === false) {
            throw new StorageException(sprintf('Could not read "%s".', $file));
        }

        return $content;
    }

    public function readMany(string $area, array $paths, string $name): array
    {
        $contents = [];
        foreach ($paths as $path) {
            $contents[$path->value] = $this->read($area, $path, $name);
        }

        return array_filter($contents, static fn (?string $content): bool => $content !== null);
    }

    public function write(string $area, StoragePath $path, string $name, string $content): void
    {
        $folder = $this->place($area, $path);
        if (!is_dir($folder) && !@mkdir($folder, 0o755, true) && !is_dir($folder)) {
            throw new StorageException(sprintf('Could not create the folder "%s".', $folder));
        }

        $temporary = $folder . '/.new-' . bin2hex(random_bytes(12));
        if (@file_put_contents($temporary, $content) !== strlen($content) || !@rename($temporary, $folder . '/.' . $name)) {
            @unlink($temporary);

            throw new StorageException(sprintf('Could not write to "%s".', $folder));
        }
    }

    public function delete(string $area, StoragePath $path): void
    {
        $folder = $this->place($area, $path);
        if (is_dir($folder)) {
            LocalFiles::delete($folder);
        }
    }

    public function move(string $area, StoragePath $from, StoragePath $to): void
    {
        $source = $this->place($area, $from);
        if (!is_dir($source)) {
            return;
        }

        $target = $this->place($area, $to);
        if (is_dir($target) && !$this->isSamePlace($area, $from, $to)) {
            LocalFiles::delete($target);
        }
        if (!is_dir(dirname($target))) {
            @mkdir(dirname($target), 0o755, true);
        }
        if (!@rename($source, $target)) {
            throw new StorageException(sprintf('Could not move "%s".', $source));
        }
    }

    /** On a disk that ignores case, two paths can be one folder. */
    public function isSamePlace(string $area, StoragePath $one, StoragePath $other): bool
    {
        $inode = (int) @fileinode($this->place($area, $one));

        return $one->equalsIgnoringCase($other) && $inode !== 0 && $inode === (int) @fileinode($this->place($area, $other));
    }

    public function copy(string $area, StoragePath $from, StoragePath $to): void
    {
        $source = $this->place($area, $from);
        if (is_dir($source)) {
            $this->copyFolder($source, $this->place($area, $to));
        }
    }

    /**
     * Runs $work while no other request changes these files.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function locked(callable $work): mixed
    {
        $lock = @fopen($this->root() . '/.lock', 'cb');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new StorageException('Could not lock the library\'s own files.');
        }

        try {
            return $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function place(string $area, StoragePath $path): string
    {
        return $this->root() . '/' . $area . ($path->isRoot() ? '' : '/' . $path->value);
    }

    private function root(): string
    {
        if ($this->root === null) {
            if (!is_dir($this->folder) && !@mkdir($this->folder, 0o755, true) && !is_dir($this->folder)) {
                throw new ConfigException(sprintf('The folder "%s" could not be created.', $this->folder));
            }
            ServerRules::closeFolder($this->folder);
            $this->root = $this->folder;
        }

        return $this->root;
    }

    private function copyFolder(string $source, string $target): void
    {
        if (!is_dir($target) && !@mkdir($target, 0o755, true)) {
            throw new StorageException(sprintf('Could not create the folder "%s".', $target));
        }

        foreach (array_diff(scandir($source) ?: [], ['.', '..']) as $name) {
            if (is_dir($source . '/' . $name)) {
                $this->copyFolder($source . '/' . $name, $target . '/' . $name);
            } elseif (!@copy($source . '/' . $name, $target . '/' . $name)) {
                throw new StorageException(sprintf('Could not copy "%s".', $source . '/' . $name));
            }
        }
    }
}
