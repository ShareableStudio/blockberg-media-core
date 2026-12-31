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

namespace Blockberg\Media\Floe;

use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

/** Asked before a file or folder gets another name: it may refuse, or have the user asked first. */
interface BeforeRename extends Floe
{
    /**
     * The permission was checked, and nothing is renamed yet. After the user said yes it is asked again.
     *
     * @return Answer|null null to go on
     */
    public function beforeRename(StoredItem $item, StoragePath $to): ?Answer;
}
