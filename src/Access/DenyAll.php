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

/** The default: nobody, until the application says who. */
final class DenyAll implements Access
{
    public function allows(Permission $permission, StoragePath $path): bool
    {
        return false;
    }
}
