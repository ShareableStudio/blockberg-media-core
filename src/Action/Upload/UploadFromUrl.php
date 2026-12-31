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
use Blockberg\Media\Exception\DisabledException;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\FileName;
use Blockberg\Media\Library\Intake;
use Blockberg\Media\Library\MediaFile;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class UploadFromUrl implements Action
{
    public function __construct(
        public readonly StoragePath $folder,
        public readonly string $url,
    ) {
    }

    public function needs(): array
    {
        return [[Permission::Upload, $this->folder]];
    }

    public function run(Services $services): MediaFile
    {
        if (!$services->config->allowUrl) {
            throw new DisabledException('Uploading from a web address is switched off.');
        }

        [$file, $name] = $services->download->fetch($this->url, $services->config->maxBytes);

        // An address often ends without an extension, or in that of the program that sent the picture.
        $name = FileName::clean($name);
        if ($services->types->typeOf($this->folder->child($name)) === null) {
            $extension = $services->types->extensionOf($file);
            if ($extension !== null) {
                $name = FileName::clean(explode('.', $name)[0] . '.' . $extension);
            }
        }

        return Intake::store($services, $this->folder, $name, $file);
    }
}
