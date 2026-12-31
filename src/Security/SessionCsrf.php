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

use Blockberg\Media\Exception\ConfigException;

/** One token for each PHP session. */
final class SessionCsrf implements Csrf
{
    private const KEY = 'blockberg_media_csrf';

    public function token(): string
    {
        $this->requireSession();
        if (!is_string($_SESSION[self::KEY] ?? null)) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::KEY];
    }

    public function check(string $token): bool
    {
        $this->requireSession();
        $expected = $_SESSION[self::KEY] ?? null;

        return is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }

    private function requireSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new ConfigException('Blockberg Media needs a session: call session_start() first, or give Config your own Csrf.');
        }
    }
}
