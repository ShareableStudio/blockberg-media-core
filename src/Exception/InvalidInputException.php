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

/** The input is missing or makes no sense. */
final class InvalidInputException extends MediaException
{
    public function errorCode(): string
    {
        return 'invalid_input';
    }
}
