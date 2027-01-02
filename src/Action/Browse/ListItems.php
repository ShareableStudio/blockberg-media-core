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

namespace Blockberg\Media\Action\Browse;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\MediaFolder;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

/**
 * One page of a folder. A search looks in the folders below it too.
 *
 * @internal
 */
final class ListItems implements Action
{
    public const MAX_PER_PAGE = 200;
    private const MAX_PAGE = 1_000_000;

    /**
     * @param list<string> $kinds `image`, `video`, `audio`, `document`, or MIME types; empty for all
     */
    public function __construct(
        public readonly StoragePath $folder,
        public readonly string $search = '',
        public readonly array $kinds = [],
        public readonly string $sort = 'name',
        public readonly bool $descending = false,
        public readonly int $page = 1,
        public readonly int $perPage = 60,
    ) {
        if (!in_array($sort, ['name', 'modified', 'size'], true)) {
            throw new InvalidInputException('Sort by name, modified or size.');
        }
        if ($page < 1 || $page > self::MAX_PAGE || $perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new InvalidInputException('There is no such page.');
        }
    }

    public function needs(): array
    {
        return [[Permission::View, $this->folder]];
    }

    /**
     * @return array<string, mixed>
     */
    public function run(Services $services): array
    {
        $folders = [];
        $files = [];
        $this->collect($services, $this->folder, self::composed($this->search), $folders, $files);

        usort($folders, fn (StoredItem $a, StoredItem $b): int => $this->byName($a, $b));
        usort($files, $this->compare(...));

        $total = count($files);
        $page = array_slice($files, ($this->page - 1) * $this->perPage, $this->perPage);

        return [
            'folder' => $this->folder->value,
            'can' => array_values(array_map(
                fn (Permission $permission): string => $permission->name,
                array_filter(Permission::cases(), fn (Permission $permission): bool => $services->isAllowed($permission, $this->folder)),
            )),
            'folders' => array_map(fn (StoredItem $item): MediaFolder => new MediaFolder($item->path, $item->modified), $folders),
            'files' => $services->describeAll($page),
            'total' => $total,
            'page' => $this->page,
            'pages' => max(1, (int) ceil($total / $this->perPage)),
        ];
    }

    /**
     * @param list<StoredItem> $folders
     * @param list<StoredItem> $files
     */
    private function collect(Services $services, StoragePath $folder, string $search, array &$folders, array &$files): void
    {
        foreach ($services->storage->list($folder) as $item) {
            if (!$services->isAllowed(Permission::View, $item->path)) {
                continue;
            }

            $matches = $search === '' || mb_stripos(self::composed($item->path->name()), $search) !== false;
            if ($item->isFolder) {
                if ($matches) {
                    $folders[] = $item;
                }
                if ($search !== '') {
                    $this->collect($services, $item->path, $search, $folders, $files);
                }
            } elseif ($matches && $this->isWanted($services, $item)) {
                $files[] = $item;
            }
        }
    }

    /** macOS writes a letter and its mark as two characters, people who search mostly as one. */
    private static function composed(string $text): string
    {
        return \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
    }

    private function isWanted(Services $services, StoredItem $item): bool
    {
        $type = $services->types->typeOf($item->path);

        return $type !== null
            && ($this->kinds === [] || in_array($type->kind, $this->kinds, true) || in_array($type->mime, $this->kinds, true));
    }

    private function compare(StoredItem $a, StoredItem $b): int
    {
        $order = match ($this->sort) {
            'modified' => $a->modified <=> $b->modified,
            'size' => $a->size <=> $b->size,
            default => 0,
        };
        $order = $order === 0 ? $this->byName($a, $b) : $order;

        return $this->descending ? -$order : $order;
    }

    private function byName(StoredItem $a, StoredItem $b): int
    {
        return strnatcasecmp($a->path->name(), $b->path->name()) ?: strcmp($a->path->value, $b->path->value);
    }
}
