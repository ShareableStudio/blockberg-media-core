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

namespace Blockberg\Media\Exception;

/** Too many bytes, or too many pixels. */
final class FileTooLargeException extends MediaException
{
    public function errorCode(): string
    {
        return 'too_large';
    }
}
