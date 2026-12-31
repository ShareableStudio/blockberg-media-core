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

/** A web address that is not allowed, or did not answer with a file. */
final class UrlRefusedException extends MediaException
{
    public function errorCode(): string
    {
        return 'url_refused';
    }
}
