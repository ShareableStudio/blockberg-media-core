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
use Blockberg\Media\Storage\StoragePath;

/**
 * One thing the library can do. The constructor takes the input.
 *
 * @internal
 */
interface Action
{
    /**
     * What the user must be allowed to do, and where. All of it is checked before run().
     *
     * @return non-empty-list<array{Permission, StoragePath}>
     */
    public function needs(): array;

    public function run(Services $services): mixed;
}
