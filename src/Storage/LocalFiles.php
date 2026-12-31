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

namespace Blockberg\Media\Storage;

use Blockberg\Media\Exception\StorageException;

/** @internal */
final class LocalFiles
{
    /** Deletes a file, or a folder with everything in it. A link is removed, never followed. */
    public static function delete(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            $names = @scandir($path, SCANDIR_SORT_NONE);
            if ($names === false) {
                throw new StorageException(sprintf('Could not read the folder "%s".', $path));
            }

            foreach (array_diff($names, ['.', '..']) as $name) {
                self::delete($path . '/' . $name);
            }

            if (!@rmdir($path)) {
                throw new StorageException(sprintf('Could not delete the folder "%s".', $path));
            }

            return;
        }

        // On Windows a link to a folder is removed with rmdir().
        if (!@unlink($path) && !(is_link($path) && @rmdir($path))) {
            throw new StorageException(sprintf('Could not delete "%s".', $path));
        }
    }
}
