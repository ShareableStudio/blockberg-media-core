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

namespace Blockberg\Media\Library;

/**
 * Names for clean addresses: `Ảnh Đẹp.JPG` becomes `anh-dep.jpg`.
 *
 * @internal
 */
final class Slug
{
    /** Latin letters with marks, so the result is the same on a server without the extension intl. */
    private const LETTERS = [
        'a' => 'àáảãạăằắẳẵặâầấẩẫậäåāąǎ',
        'ae' => 'æ',
        'c' => 'çćčĉċ',
        'd' => 'đďð',
        'e' => 'èéẻẽẹêềếểễệëēęěėĕ',
        'g' => 'ğĝġģ',
        'h' => 'ĥħ',
        'i' => 'ìíỉĩịîïīįıĭ',
        'j' => 'ĵ',
        'k' => 'ķ',
        'l' => 'łľĺļ',
        'n' => 'ñńňņ',
        'o' => 'òóỏõọôồốổỗộơờớởỡợöøōőŏ',
        'oe' => 'œ',
        'r' => 'řŕŗ',
        's' => 'śšşșŝ',
        'ss' => 'ß',
        't' => 'ťţțŧ',
        'th' => 'þ',
        'u' => 'ùúủũụưừứửữựûüūůűųŭ',
        'w' => 'ŵ',
        'y' => 'ỳýỷỹỵÿŷ',
        'z' => 'źžż',
    ];

    public static function file(string $name): string
    {
        $dot = strrpos($name, '.');
        if ($dot === false) {
            return self::folder($name) ?: 'file';
        }

        $base = self::folder(substr($name, 0, $dot));

        return ($base === '' ? 'file' : $base) . '.' . strtolower(substr($name, $dot + 1));
    }

    /** Empty when nothing of the name is left. */
    public static function folder(string $name): string
    {
        $name = mb_strtolower(mb_scrub($name, 'UTF-8'), 'UTF-8');
        foreach (self::LETTERS as $plain => $marked) {
            $name = str_replace(mb_str_split($marked, 1, 'UTF-8'), $plain, $name);
        }
        // macOS sends a letter and its mark as two characters.
        $name = (string) preg_replace('/\p{Mn}+/u', '', $name);

        // Other scripts. Without intl their letters stay as they are: better than a file without a name.
        if (preg_match('/[^\x00-\x7F]/', $name) === 1 && class_exists(\Transliterator::class)) {
            $latin = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()')?->transliterate($name);
            $name = is_string($latin) ? $latin : $name;
        }

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', $name), '-');
    }
}
