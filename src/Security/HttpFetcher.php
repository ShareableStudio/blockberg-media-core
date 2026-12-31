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

namespace Blockberg\Media\Security;

use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\UrlRefusedException;

/**
 * One request, to exactly the server it is given. It never follows a redirect: that address has to be checked first.
 *
 * @internal
 */
interface HttpFetcher
{
    /**
     * @param resource $output receives the body
     *
     * @return array{status: int, location: string|null, name: string|null} name: from Content-Disposition
     *
     * @throws UrlRefusedException
     * @throws FileTooLargeException
     */
    public function fetch(UrlTarget $target, $output, int $maxBytes): array;
}
