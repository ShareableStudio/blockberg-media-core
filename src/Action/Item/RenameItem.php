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
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\MediaFile;
use Blockberg\Media\Library\MediaFolder;
use Blockberg\Media\Library\Mover;
use Blockberg\Media\Library\Names;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class RenameItem implements Action
{
    public readonly StoragePath $to;

    public function __construct(
        public readonly StoragePath $path,
        string $name,
        Names $names = new Names(),
        public readonly bool $isConfirmed = false,
    ) {
        // The disk may not be asked before the permission is checked, so the old name tells a file from a folder.
        $name = $path->extension() === '' ? $names->folder($name) : $names->file($name);
        $this->to = $path->parent()->child($name);
    }

    public function needs(): array
    {
        return [[Permission::View, $this->path], [Permission::Rename, $this->path], [Permission::Rename, $this->to]];
    }

    public function run(Services $services): MediaFile|MediaFolder
    {
        $item = $services->item($this->path);
        if ($item->isFolder) {
            $services->types->checkFolderName($this->to->name());
        } else {
            $services->types->checkRename($this->path, $this->to);
        }

        if (!$this->path->equals($this->to)) {
            // Told before a floe asks something. A name that differs only in case may be the same file: the storage knows.
            if (strcasecmp($this->path->value, $this->to->value) !== 0 && $services->isTaken($this->to)) {
                throw new ConflictException('Something with this name exists already.');
            }
            $services->hooks->beforeRename($item, $this->to, $this->isConfirmed);
            Mover::move($services, $item, $this->to);
        }

        return $item->isFolder ? new MediaFolder($this->to, $item->modified) : $services->describePath($this->to);
    }
}
