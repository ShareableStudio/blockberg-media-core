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

namespace Blockberg\Media\Library;

use Blockberg\Media\Storage\StoragePath;

final class MediaFolder implements \JsonSerializable
{
    public function __construct(
        public readonly StoragePath $path,
        public readonly int $modified,
    ) {
    }

    /**
     * @return array{id: string, name: string, modified: int}
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->path->value, 'name' => $this->path->name(), 'modified' => $this->modified];
    }
}
