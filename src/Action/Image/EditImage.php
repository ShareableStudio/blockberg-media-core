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

namespace Blockberg\Media\Action\Image;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Event\ImageEdited;
use Blockberg\Media\Exception\ImageException;
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Image\ImageInfo;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\FileName;
use Blockberg\Media\Library\MediaFile;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\TemporaryFile;

/** @internal */
final class EditImage implements Action
{
    public function __construct(
        public readonly StoragePath $file,
        public readonly ImageEdit $edit,
        public readonly bool $asCopy = false,
        public readonly bool $isConfirmed = false,
    ) {
        if ($edit->changesNothing()) {
            throw new InvalidInputException('Nothing was changed.');
        }
    }

    public function needs(): array
    {
        $needs = [[Permission::EditImage, $this->file]];

        return $this->asCopy
            ? [...$needs, [Permission::View, $this->file], [Permission::Copy, $this->file], [Permission::Copy, $this->file->parent()]]
            : $needs;
    }

    public function run(Services $services): MediaFile
    {
        [$picture, $mime] = $services->picture($this->file);
        if (ImageInfo::isAnimated($picture->content(), $mime)) {
            throw new ImageException('A moving picture can\'t be edited: it would stand still.');
        }
        if (!$this->asCopy) {
            $services->hooks->beforeEdit($services->storedFile($this->file), $this->isConfirmed);
        }

        $result = new TemporaryFile();
        $services->images?->edit($picture->path, $mime, $result->path, $mime, $this->edit);

        $target = $this->asCopy ? FileName::free($this->file, $services->isTaken(...)) : $this->file;
        $content = $result->open();
        try {
            $services->storage->write($target, $content, replace: !$this->asCopy);
        } finally {
            fclose($content);
        }

        if ($this->asCopy) {
            $services->details->copy($this->file, $target);
        } else {
            $services->forget($this->file);
        }

        $file = $services->describePath($target);
        $services->dispatch(new ImageEdited($this->file, $file));

        return $file;
    }
}
