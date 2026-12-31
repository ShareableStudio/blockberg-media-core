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

/** What is stored instead of an upload. */
final class ChangedUpload
{
    /**
     * @param string|null $name with the extension that belongs to the content; null to keep the name
     * @param string|null $file instead of $content: use {@see self::fromFile()}
     */
    public function __construct(
        public readonly string $content,
        public readonly ?string $name = null,
        public readonly ?string $file = null,
    ) {
    }

    /**
     * For content that is too large for the memory, such as a video.
     *
     * @param string $path of a temporary file the floe made. The library takes it over and deletes it, also when the
     *                     upload is refused, so never give a file that is still needed
     */
    public static function fromFile(string $path, ?string $name = null): self
    {
        return new self('', $name, $path);
    }
}
