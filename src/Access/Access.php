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

/**
 * Decides who may do what. Asked for every path an action touches, and for every item of a list.
 *
 * An action on a folder is asked for the folder, not for each thing in it.
 */
interface Access
{
    public function allows(Permission $permission, StoragePath $path): bool;
}
