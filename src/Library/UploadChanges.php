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

use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Floe\ChangesUploads;
use Blockberg\Media\Floe\Upload;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\TemporaryFile;

/**
 * Lets the floes change an upload before it is stored.
 *
 * @internal
 */
final class UploadChanges
{
    /**
     * @param StoragePath   $path where the file would go; its name and content were checked
     * @param TemporaryFile $file gets the new content
     *
     * @return StoragePath the same, or with the new name
     */
    public static function apply(Services $services, StoragePath $path, TemporaryFile $file): StoragePath
    {
        foreach ($services->config->floes as $floe) {
            if (!$floe instanceof ChangesUploads) {
                continue;
            }

            $mime = $services->types->checkFileName($path)->mime;
            $changed = $floe->changeUpload(new Upload($path->name(), $mime, $file->path), $services->images);
            if ($changed !== null) {
                $changed->file === null ? $file->replace($changed->content) : $file->take($changed->file);
                if ($changed->name !== null) {
                    $path = $path->parent()->child(FileName::clean($changed->name));
                }
            }

            // Also when nothing came back: the floe knows where the file is.
            if ($file->size() > $services->config->maxBytes) {
                throw new FileTooLargeException('The file became too large when it was changed.');
            }
            $services->types->checkContent($path, $file);
        }

        return $path;
    }
}
