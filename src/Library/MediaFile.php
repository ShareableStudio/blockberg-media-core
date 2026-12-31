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

/** A file as the API returns it. The first six fields are what Blockberg expects from an upload. */
final class MediaFile implements \JsonSerializable
{
    public function __construct(
        public readonly StoragePath $path,
        public readonly string $url,
        public readonly string $mime,
        public readonly string $kind,
        public readonly int $size,
        public readonly int $modified,
        public readonly string $alt = '',
        public readonly string $caption = '',
        public readonly ?int $width = null,
        public readonly ?int $height = null,
    ) {
    }

    /**
     * @return array<string, string|int|null>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->path->value,
            'url' => $this->url,
            'alt' => $this->alt,
            'width' => $this->width,
            'height' => $this->height,
            'mime' => $this->mime,
            'name' => $this->path->name(),
            'size' => $this->size,
            'caption' => $this->caption,
            'type' => $this->kind,
            'modified' => $this->modified,
        ];
    }
}
