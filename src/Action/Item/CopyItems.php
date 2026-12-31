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
use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\FileName;
use Blockberg\Media\Library\Selection;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/**
 * A copy gets a free name, so copying into the same folder works too. Who can't see an item can't copy it to where he can.
 *
 * @internal
 */
final class CopyItems implements Action
{
    private readonly Selection $selection;

    /**
     * @param list<StoragePath> $paths
     */
    public function __construct(
        array $paths,
        public readonly StoragePath $target,
    ) {
        $this->selection = new Selection($paths);
    }

    public function needs(): array
    {
        return [...$this->selection->needs(Permission::View), ...$this->selection->needs(Permission::Copy), [Permission::Copy, $this->target]];
    }

    /**
     * @return array{copied: list<array{from: string, to: string}>}
     */
    public function run(Services $services): array
    {
        foreach ($this->selection->paths as $path) {
            if ($services->item($path)->isFolder && $this->target->isWithin($path)) {
                throw new InvalidPathException('A folder can\'t be copied into itself.');
            }
        }

        $copied = [];
        foreach ($this->selection->paths as $path) {
            $to = FileName::free($this->target->child($path->name()), $services->isTaken(...));
            $services->storage->copy($path, $to);
            $services->details->copy($path, $to);
            $copied[] = ['from' => $path->value, 'to' => $to->value];
        }

        return ['copied' => $copied];
    }
}
