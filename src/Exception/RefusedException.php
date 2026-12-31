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

/** A floe refused. The message is its own text, in the language of the application. */
final class RefusedException extends MediaException
{
    public function errorCode(): string
    {
        return 'refused';
    }
}
