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

/** The type of the file is not allowed, or its content does not match it. */
final class FileTypeException extends MediaException
{
    public function errorCode(): string
    {
        return 'file_type';
    }
}
