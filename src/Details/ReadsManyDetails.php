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

namespace Blockberg\Media\Details;

use Blockberg\Media\Storage\StoragePath;

/** For a store that reads the texts of a whole page of files faster together than one by one. */
interface ReadsManyDetails extends DetailsStore
{
    /**
     * @param list<StoragePath> $files
     *
     * @return array<string, Details> by path, one for every file asked for
     */
    public function getMany(array $files): array;
}
