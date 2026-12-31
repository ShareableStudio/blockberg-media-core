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
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Image\Thumbnails;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\FileContent;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class ShowThumbnail implements Action
{
    public function __construct(
        public readonly StoragePath $file,
        public readonly int $size = 320,
    ) {
        if (!in_array($size, Thumbnails::SIZES, true)) {
            throw new InvalidInputException(sprintf('The size is one of %s.', implode(', ', Thumbnails::SIZES)));
        }
    }

    public function needs(): array
    {
        return [[Permission::View, $this->file]];
    }

    public function run(Services $services): FileContent
    {
        $item = $services->storedFile($this->file);
        $content = $services->thumbnails->find($item, $this->size);
        if ($content === null) {
            [$picture, $mime] = $services->picture($this->file);
            $content = $services->thumbnails->make($item, $this->size, $picture, $mime);
        }

        $mime = $services->thumbnails->mimeFor($services->types->typeOf($this->file)?->mime ?? '');

        return new FileContent($content, $mime, strlen($content));
    }
}
