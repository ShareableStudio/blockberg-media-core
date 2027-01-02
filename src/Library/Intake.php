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

use Blockberg\Media\Event\FileUploaded;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\TemporaryFile;

/**
 * The one way a new file gets into the library: checked, cleaned, under a free name.
 *
 * @internal
 */
final class Intake
{
    public static function store(Services $services, StoragePath $folder, string $name, TemporaryFile $file): MediaFile
    {
        $path = $folder->child($services->names->file(FileName::clean($name)));
        $services->types->checkContent($path, $file);
        $path = UploadChanges::apply($services, $path, $file);
        $path = FileName::free($path, $services->isTaken(...));
        $services->hooks->beforeUpload($path, $services->types->checkFileName($path)->mime, $file->size());

        // Of a file that was removed in another way than through the library. Damaged details stop the upload here.
        $left = $services->details->get($path);

        $content = $file->open();
        try {
            $services->storage->write($path, $content);
        } finally {
            fclose($content);
        }
        if ($left->alt !== '' || $left->caption !== '') {
            $services->details->delete($path);
        }

        $stored = $services->describePath($path);
        $services->dispatch(new FileUploaded($stored));

        return $stored;
    }
}
