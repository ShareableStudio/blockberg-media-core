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

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

/**
 * Remembers the size of pictures, one list for each folder. For a storage where opening every picture of a page is
 * slow.
 *
 * Not locked: when two requests write at once, the size that got lost is read from the picture again.
 *
 * @internal
 */
final class ImageSizes
{
    private const AREA = 'sizes';
    private const FILE = 'sizes.json';

    public function __construct(
        private readonly DataStorage $files,
    ) {
    }

    /**
     * @param list<StoredItem> $items
     * @param callable(StoredItem): ?array{int, int} $measure asked for the pictures that are not known yet
     *
     * @return array<string, ?array{int, int}> width and height by path; null for a picture that can't be read
     */
    public function of(array $items, callable $measure): array
    {
        $folders = [];
        foreach ($items as $item) {
            $folders[$item->path->parent()->value][] = $item;
        }

        $sizes = [];
        foreach ($folders as $pictures) {
            $folder = $pictures[0]->path->parent();
            $known = $before = $this->load($folder);
            foreach ($pictures as $item) {
                $name = $item->path->name();
                $version = $item->version !== '' ? $item->version : $item->modified . '-' . $item->size;
                $entry = $known[$name] ?? null;
                if (!is_array($entry) || ($entry[0] ?? null) !== $version) {
                    $size = $measure($item);
                    $entry = $known[$name] = $size === null ? [$version] : [$version, ...$size];
                }
                $sizes[$item->path->value] = is_int($entry[1] ?? null) && is_int($entry[2] ?? null) ? [$entry[1], $entry[2]] : null;
            }

            if ($known !== $before) {
                $this->save($folder, $known);
            }
        }

        return $sizes;
    }

    /** After a folder left this path. The entry of a file is never used for another one: the version differs. */
    public function forget(StoragePath $folder): void
    {
        $this->files->delete(self::AREA, $folder);
    }

    /**
     * @param array<string, mixed> $known
     */
    private function save(StoragePath $folder, array $known): void
    {
        $json = json_encode((object) $known, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            $this->files->write(self::AREA, $folder, self::FILE, $json);
        } catch (StorageException|ConfigException) {
            // Only slower the next time: no reason to refuse the list people asked for.
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(StoragePath $folder): array
    {
        // Damaged is as good as empty: everything in it can be read from the pictures.
        $known = json_decode($this->files->read(self::AREA, $folder, self::FILE) ?? '', true);

        return is_array($known) ? $known : [];
    }
}
