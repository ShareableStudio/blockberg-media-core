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

use Blockberg\Media\Storage\Storage;

/**
 * Keeps the files of the library somewhere else than in a folder on this server.
 *
 * Only one floe can do this, and not together with the option `storage`.
 */
interface StoresFiles extends Floe
{
    /** Asked for when it is first needed. Whether someone may do something was checked before. */
    public function storage(): Storage;
}
