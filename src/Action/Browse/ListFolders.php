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
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\MediaFolder;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/**
 * The folders directly in a folder, for the tree.
 *
 * @internal
 */
final class ListFolders implements Action
{
    public function __construct(
        public readonly StoragePath $folder,
    ) {
    }

    public function needs(): array
    {
        return [[Permission::View, $this->folder]];
    }

    /**
     * @return array{folders: list<MediaFolder>}
     */
    public function run(Services $services): array
    {
        $folders = [];
        foreach ($services->storage->list($this->folder) as $item) {
            if ($item->isFolder && $services->isAllowed(Permission::View, $item->path)) {
                $folders[] = new MediaFolder($item->path, $item->modified);
            }
        }
        usort($folders, fn (MediaFolder $a, MediaFolder $b): int => strnatcasecmp($a->path->name(), $b->path->name()));

        return ['folders' => $folders];
    }
}
