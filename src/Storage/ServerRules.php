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

namespace Blockberg\Media\Storage;

use Blockberg\Media\Exception\ConfigException;

/**
 * The `.htaccess` files that keep Apache from running what was uploaded. nginx needs a rule of its own
 * (docs/security.md).
 *
 * @internal
 */
final class ServerRules
{
    private const UPLOADS = <<<'HTACCESS'
        # Written by Blockberg Media: nothing in this folder is ever run. Changes are kept.
        <IfModule mod_php.c>
            php_flag engine off
        </IfModule>
        <IfModule mod_php7.c>
            php_flag engine off
        </IfModule>

        # Everything is sent as it is, whatever handler the server has for its extension
        SetHandler default-handler

        # Hidden files, and names a server could take for a script
        <FilesMatch "(?i)(^\.|\.(php\d*|phtml|phps|pht|phar|cgi|fcgi|pl|py|rb|sh|asp|aspx|jsp|shtml|htaccess)(\.|$))">
            Require all denied
        </FilesMatch>

        <IfModule mod_headers.c>
            Header set X-Content-Type-Options "nosniff"
            <FilesMatch "(?i)\.svg$">
                Header set Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox"
            </FilesMatch>
        </IfModule>

        HTACCESS;

    private const PRIVATE = <<<'HTACCESS'
        # Written by Blockberg Media: this folder is not for visitors.
        Require all denied

        HTACCESS;

    public static function protectUploads(string $folder): void
    {
        self::write($folder, self::UPLOADS);
    }

    public static function closeFolder(string $folder): void
    {
        self::write($folder, self::PRIVATE);
    }

    private static function write(string $folder, string $rules): void
    {
        $file = $folder . '/.htaccess';
        if (is_file($file)) {
            return;
        }

        if (@file_put_contents($file, $rules, LOCK_EX) === false) {
            throw new ConfigException(sprintf('Could not write "%s". The web server needs to be able to write there.', $file));
        }
    }
}
