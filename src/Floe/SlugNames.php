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

use Blockberg\Media\Library\Slug;

/**
 * Names for clean addresses: `Ảnh Đẹp.JPG` becomes `anh-dep.jpg`. The option `slugNames: true` adds it too.
 */
final class SlugNames implements NamesItems
{
    public function fileName(string $name): string
    {
        return Slug::file($name);
    }

    public function folderName(string $name): string
    {
        return Slug::folder($name);
    }
}
