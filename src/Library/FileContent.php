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

/**
 * Bytes to send.
 *
 * @internal
 */
final class FileContent
{
    /**
     * @param resource|string $content
     */
    public function __construct(
        public readonly mixed $content,
        public readonly string $mime,
        public readonly int $size,
        public readonly ?string $downloadName = null,
    ) {
    }
}
