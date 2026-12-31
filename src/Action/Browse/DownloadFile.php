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
use Blockberg\Media\Library\FileContent;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class DownloadFile implements Action
{
    public function __construct(
        public readonly StoragePath $file,
    ) {
    }

    public function needs(): array
    {
        return [[Permission::View, $this->file]];
    }

    public function run(Services $services): FileContent
    {
        $item = $services->storedFile($this->file);

        return new FileContent(
            $services->storage->read($this->file),
            $services->types->typeOf($this->file)?->mime ?? 'application/octet-stream',
            $item->size,
            $this->file->name(),
        );
    }
}
