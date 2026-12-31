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

namespace Blockberg\Media\Action\Item;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Event\ItemDeleted;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\Selection;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class DeleteItems implements Action
{
    private readonly Selection $selection;

    /**
     * @param list<StoragePath> $paths
     */
    public function __construct(
        array $paths,
        public readonly bool $isConfirmed = false,
    ) {
        $this->selection = new Selection($paths);
    }

    public function needs(): array
    {
        return $this->selection->needs(Permission::Delete);
    }

    /**
     * @return array{deleted: list<string>}
     */
    public function run(Services $services): array
    {
        $items = array_map($services->item(...), $this->selection->paths);
        $services->hooks->beforeDelete($items, $this->isConfirmed);

        $deleted = [];
        foreach ($items as $item) {
            $services->storage->delete($item->path);
            $services->details->delete($item->path);
            $services->forget($item->path, $item->isFolder);
            $services->dispatch(new ItemDeleted($item->path, $item->isFolder));
            $deleted[] = $item->path->value;
        }

        return ['deleted' => $deleted];
    }
}
