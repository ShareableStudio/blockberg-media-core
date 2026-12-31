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

use Blockberg\Media\Storage\DataStorage;

/**
 * Keeps the library's own data, thumbnails, alt texts and captions, somewhere else than in `dataFolder`.
 *
 * The texts of each file are an entry of their own there. What `dataFolder` holds already is not taken along.
 *
 * Only one floe can do this. Null leaves the data in `dataFolder`.
 */
interface StoresData extends Floe
{
    public function dataStorage(): ?DataStorage;
}
