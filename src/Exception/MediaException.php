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

/**
 * What went wrong with a request. The message is safe to show to a user; the code names the case for a client.
 */
abstract class MediaException extends \RuntimeException
{
    abstract public function errorCode(): string;
}
