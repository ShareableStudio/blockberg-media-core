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

use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class FileName
{
    private const MAX_BYTES = 120;

    /**
     * Makes a usable name of what a browser or another server calls the file. Only the form is corrected; whether the
     * type is allowed is for the FileTypeGuard.
     */
    public static function clean(string $name): string
    {
        $name = mb_scrub($name, 'UTF-8');
        $name = (string) preg_replace('#^.*[/\\\\]#us', '', $name);
        $name = (string) preg_replace('/[\p{C}:*?"<>|%#]+/u', '-', $name);
        $name = (string) preg_replace('/\s+/u', ' ', $name);

        $dot = strrpos($name, '.');
        $extension = $dot === false ? '' : strtolower(trim(substr($name, $dot + 1)));
        $base = trim($dot === false ? $name : substr($name, 0, $dot), " .\t");
        $base = rtrim(mb_strcut($base, 0, self::MAX_BYTES, 'UTF-8'), ' .');

        return ($base === '' ? 'file' : $base) . ($extension === '' ? '' : '.' . $extension);
    }

    /**
     * The path itself, or `cat-2.jpg`, `cat-3.jpg` … when it is taken.
     *
     * @param callable(StoragePath): bool $isTaken
     */
    public static function free(StoragePath $wanted, callable $isTaken): StoragePath
    {
        if (!$isTaken($wanted)) {
            return $wanted;
        }

        $dot = strrpos($wanted->name(), '.');
        $base = $dot === false ? $wanted->name() : substr($wanted->name(), 0, $dot);
        $extension = $dot === false ? '' : substr($wanted->name(), $dot);

        for ($number = 2; $number <= 1000; $number++) {
            $path = $wanted->parent()->child($base . '-' . $number . $extension);
            if (!$isTaken($path)) {
                return $path;
            }
        }

        throw new InvalidPathException('There are too many files with this name.');
    }
}
