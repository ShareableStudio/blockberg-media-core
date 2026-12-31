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

/**
 * A plugin of Blockberg: adds something to the library. Give it to `Config`: `floes: [new SlugNames()]`.
 *
 * This interface alone does nothing: a floe implements the interface of each place it wants to take part in, such as
 * {@see NamesItems}.
 */
interface Floe
{
}
