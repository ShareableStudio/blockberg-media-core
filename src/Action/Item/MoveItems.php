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
use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\Mover;
use Blockberg\Media\Library\Selection;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class MoveItems implements Action
{
    private readonly Selection $selection;

    /**
     * @param list<StoragePath> $paths
     */
    public function __construct(
        array $paths,
        public readonly StoragePath $target,
        public readonly bool $isConfirmed = false,
    ) {
        $this->selection = new Selection($paths);
    }

    public function needs(): array
    {
        return [...$this->selection->needs(Permission::View), ...$this->selection->needs(Permission::Move), [Permission::Move, $this->target]];
    }

    /**
     * @return array{moved: list<array{from: string, to: string}>}
     */
    public function run(Services $services): array
    {
        // Everything is looked at first, so a clash with the last one does not leave the first ones moved.
        $moves = [];
        foreach ($this->selection->paths as $path) {
            $item = $services->item($path);
            $to = $this->target->child($path->name());
            if ($item->isFolder && $this->target->isWithin($path)) {
                throw new InvalidPathException('A folder can\'t be moved into itself.');
            }
            if (isset($moves[$to->value]) || $services->isTaken($to)) {
                throw new ConflictException(sprintf('"%s" exists already in that folder.', $path->name()));
            }
            $moves[$to->value] = [$item, $to];
        }

        $services->hooks->beforeMove(array_column(array_values($moves), 0), $this->target, $this->isConfirmed);

        $moved = [];
        foreach ($moves as [$item, $to]) {
            Mover::move($services, $item, $to);
            $moved[] = ['from' => $item->path->value, 'to' => $to->value];
        }

        return ['moved' => $moved];
    }
}
