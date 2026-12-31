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

namespace Blockberg\Media\Access;

use Blockberg\Media\Storage\StoragePath;

/** Access from a function: `fn (Permission $permission, StoragePath $path): bool`, both optional. */
final class CallbackAccess implements Access
{
    public function __construct(
        private readonly \Closure $callback,
    ) {
    }

    public function allows(Permission $permission, StoragePath $path): bool
    {
        // Only a real true: a forgotten return, or a user object, must not open the library.
        return ($this->callback)($permission, $path) === true;
    }
}
