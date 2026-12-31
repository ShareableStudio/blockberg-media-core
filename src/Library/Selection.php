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

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Storage\StoragePath;

/**
 * The files and folders one request is about.
 *
 * @internal
 */
final class Selection
{
    private const MAX = 500;

    /** @var non-empty-list<StoragePath> without what lies in a folder that is also chosen */
    public readonly array $paths;

    /**
     * @param list<StoragePath> $paths
     */
    public function __construct(array $paths)
    {
        if ($paths === [] || count($paths) > self::MAX) {
            throw new InvalidInputException(sprintf('Choose between 1 and %d files or folders.', self::MAX));
        }

        $kept = [];
        foreach ($paths as $index => $path) {
            if ($path->isRoot()) {
                throw new InvalidInputException('This can\'t be done with the main folder.');
            }

            foreach ($paths as $otherIndex => $other) {
                $isRepeated = $path->equals($other) && $otherIndex < $index;
                if ($isRepeated || (!$path->equals($other) && $path->isWithin($other))) {
                    continue 2;
                }
            }
            $kept[] = $path;
        }

        /** @var non-empty-list<StoragePath> $kept the outermost path is always kept */
        $this->paths = $kept;
    }

    /**
     * @return non-empty-list<array{Permission, StoragePath}>
     */
    public function needs(Permission $permission): array
    {
        return array_map(fn (StoragePath $path): array => [$permission, $path], $this->paths);
    }
}
