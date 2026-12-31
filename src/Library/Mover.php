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

namespace Blockberg\Media\Library;

use Blockberg\Media\Event\ItemMoved;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

/**
 * Moves a file or folder together with what belongs to it.
 *
 * @internal
 */
final class Mover
{
    public static function move(Services $services, StoredItem $item, StoragePath $to): void
    {
        // Damaged details stop the move before it starts, not half way.
        $services->details->get($item->path);
        $services->details->get($to);

        $services->storage->move($item->path, $to);
        $services->details->move($item->path, $to);
        $services->forget($item->path, $item->isFolder);
        $services->dispatch(new ItemMoved($item->path, $to, $item->isFolder));
    }
}
