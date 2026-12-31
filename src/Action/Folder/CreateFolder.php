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

namespace Blockberg\Media\Action\Folder;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\MediaFolder;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class CreateFolder implements Action
{
    public readonly StoragePath $folder;

    public function __construct(
        public readonly StoragePath $parent,
        string $name,
    ) {
        $this->folder = $parent->child($name);
    }

    public function needs(): array
    {
        return [[Permission::CreateFolder, $this->parent], [Permission::CreateFolder, $this->folder]];
    }

    public function run(Services $services): MediaFolder
    {
        $services->types->checkFolderName($this->folder->name());
        $services->storage->createFolder($this->folder);

        return new MediaFolder($this->folder, $services->item($this->folder)->modified);
    }
}
