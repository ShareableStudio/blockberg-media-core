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

/** Asked before files or folders go into another folder: it may refuse, or have the user asked first. */
interface BeforeMove extends Floe
{
    /**
     * The permission was checked, and nothing is moved yet. After the user said yes it is asked again.
     *
     * @param list<StoredItem> $items  all that was chosen. What is in a chosen folder is not listed
     * @param StoragePath      $folder where they go
     *
     * @return Answer|null null to go on
     */
    public function beforeMove(array $items, StoragePath $folder): ?Answer;
}
