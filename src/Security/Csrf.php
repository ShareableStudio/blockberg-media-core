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

/** Proof that a request comes from a page of the application. Checked for every POST. */
interface Csrf
{
    public function token(): string;

    public function check(string $token): bool;
}
