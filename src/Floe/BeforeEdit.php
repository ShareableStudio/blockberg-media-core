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

use Blockberg\Media\Storage\StoredItem;

/** Asked before an edited picture replaces the old one: it may refuse, or have the user asked first. */
interface BeforeEdit extends Floe
{
    /**
     * The permission was checked, and nothing is changed yet. After the user said yes it is asked again. It is not
     * asked when the result is saved as a copy.
     *
     * @return Answer|null null to go on
     */
    public function beforeEdit(StoredItem $image): ?Answer;
}
