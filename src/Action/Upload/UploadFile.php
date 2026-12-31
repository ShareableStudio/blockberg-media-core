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

namespace Blockberg\Media\Action\Upload;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\Intake;
use Blockberg\Media\Library\MediaFile;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\TemporaryFile;

/** @internal */
final class UploadFile implements Action
{
    /**
     * @param resource $content
     */
    public function __construct(
        public readonly StoragePath $folder,
        public readonly string $name,
        private readonly mixed $content,
    ) {
    }

    public function needs(): array
    {
        return [[Permission::Upload, $this->folder]];
    }

    public function run(Services $services): MediaFile
    {
        $file = TemporaryFile::fromStream($this->content, $services->config->maxBytes);

        return Intake::store($services, $this->folder, $this->name, $file);
    }
}
