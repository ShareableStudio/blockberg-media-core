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

/**
 * Reads the option `moreTypes`: names of known types, and types an application declares itself.
 *
 *     ['doc', 'dwg' => ['mime' => 'image/vnd.dwg', 'detected' => ['image/vnd.dwg'], 'kind' => 'document']]
 *
 * @internal
 */
final class MoreTypes
{
    private const KINDS = ['image', 'video', 'audio', 'document'];
    private const KEYS = ['mime', 'detected', 'kind', 'starts'];

    /** What browsers show as a page, or run, beside the names FileTypeGuard refuses everywhere. */
    private const ACTIVE = '/^(svgz?|xml|xslt?|xsd|dtd|rss|atom|rdf|owl|mathml|mml|gpx|kml|dae|wsdl|xspf|smil?|xul|xbl|xaml|xap'
        . '|mht|mhtml|eml|css|jse|wasm|swf|htc|url|webloc|lnk|scr|pif|cpl|reg|vbe|wsf|wsh|class|war|ear'
        . '|aspq|ascx|asax|axd|svc|soap|rem|master|idc|cdx|cdxml|jsw|jsv|jws|jspa|jhtml|dhtml|stml|phpt|rhtml|erb|ejs|dfxp)$/';

    /** The same by MIME type. OpenXML is Office, PostScript is a page for a printer. */
    private const ACTIVE_MIME = '~html|(?<!open)xml|svg|(?<!post)script|css|xsl|php|perl|python|ruby|java|shell|flash|wasm|httpd'
        . '|^multipart/|^message/|x-(c?sh|bat|lua|tcl|msdos.*|msi)$|/hta$|cache-manifest|dosexec|executable|sharedlib|mach-binary|msdownload|ms-msi$~';

    /**
     * @param array<mixed>            $moreTypes
     * @param array<string, FileType> $known     by extension
     *
     * @return array<string, FileType> by extension
     */
    public static function read(array $moreTypes, array $known): array
    {
        $types = [];
        foreach ($moreTypes as $extension => $given) {
            if (is_string($given)) {
                $name = strtolower($given);
                $types[$name] = self::known($name, $known);
            } else {
                $name = strtolower((string) $extension);
                $types[$name] = self::own($name, $given, $known);
            }
        }

        return $types;
    }

    /**
     * @param array<string, FileType> $known
     */
    private static function known(string $name, array $known): FileType
    {
        if ($name === 'svg') {
            throw new ConfigException('SVG files can hold scripts. To allow them, cleaned on upload, set allowSvg: true instead of naming svg in moreTypes.');
        }

        return $known[$name] ?? throw new ConfigException(sprintf(
            'The file type "%s" in moreTypes is not known. Known are: %s. A type of your own needs its MIME type: [\'%1$s\' => [\'mime\' => \'…\']].',
            $name,
            implode(', ', array_keys($known)),
        ));
    }

    /**
     * @param array<string, FileType> $known
     */
    private static function own(string $name, mixed $given, array $known): FileType
    {
        if (preg_match('/^(?=.*[a-z])[a-z0-9]{1,16}$/D', $name) !== 1) {
            throw new ConfigException(sprintf('"%s" in moreTypes is not an extension: letters and digits, with at least one letter, without the dot.', $name));
        }
        if (FileTypeGuard::isScript($name) || FileTypeGuard::isScriptForNewFiles($name) || preg_match(self::ACTIVE, $name) === 1) {
            throw new ConfigException(sprintf('The file type "%s" in moreTypes can\'t be allowed: a server or a browser could run it.', $name));
        }
        if (isset($known[$name])) {
            throw new ConfigException(sprintf('The file type "%s" in moreTypes is known already: give only its name.', $name));
        }
        if (!is_array($given)) {
            throw new ConfigException(sprintf('The file type "%s" in moreTypes needs a list with its MIME type: [\'mime\' => \'…\'].', $name));
        }

        $unknown = array_diff(array_keys($given), self::KEYS);
        if ($unknown !== []) {
            throw new ConfigException(sprintf('The file type "%s" in moreTypes has "%s"; it can have %s.', $name, implode('", "', $unknown), implode(', ', self::KEYS)));
        }

        $mime = self::mimes($name, 'mime', [$given['mime'] ?? null])[0];
        $detected = self::mimes($name, 'detected', $given['detected'] ?? [$mime]);
        $kind = $given['kind'] ?? 'document';
        if (!in_array($kind, self::KINDS, true)) {
            throw new ConfigException(sprintf('The "kind" of the file type "%s" in moreTypes is one of %s.', $name, implode(', ', self::KINDS)));
        }

        $starts = $given['starts'] ?? [];
        if (!is_array($starts) || array_filter($starts, static fn (mixed $bytes): bool => !is_string($bytes) || $bytes === '') !== []) {
            throw new ConfigException(sprintf('"starts" of the file type "%s" in moreTypes is a list of the first bytes the file may have.', $name));
        }
        // PHP says this of everything it does not know, so it says nothing.
        if ($starts === [] && in_array('application/octet-stream', $detected, true)) {
            throw new ConfigException(sprintf(
                'The file type "%s" in moreTypes allows any content with application/octet-stream. Also give the first bytes of such a file: \'starts\' => [\'…\'].',
                $name,
            ));
        }

        return new FileType($kind, [$name], $mime, $detected, array_values($starts), isDefault: false);
    }

    /**
     * @return non-empty-list<string>
     */
    private static function mimes(string $name, string $key, mixed $given): array
    {
        if (!is_array($given) || $given === []) {
            throw new ConfigException(sprintf('"%s" of the file type "%s" in moreTypes is a list of MIME types.', $key, $name));
        }

        $mimes = [];
        foreach ($given as $mime) {
            if (!is_string($mime) || preg_match('~^[a-z0-9][a-z0-9!#$&^_.+-]*/[a-z0-9][a-z0-9!#$&^_.+-]*$~iD', $mime) !== 1) {
                throw new ConfigException(sprintf('"%s" of the file type "%s" in moreTypes needs a MIME type such as image/vnd.dwg.', $key, $name));
            }
            if (preg_match(self::ACTIVE_MIME, strtolower($mime)) === 1) {
                throw new ConfigException(sprintf('The file type "%s" in moreTypes can\'t have the MIME type %s: a server or a browser could run it.', $name, $mime));
            }
            $mimes[] = $mime;
        }

        return $mimes;
    }
}
