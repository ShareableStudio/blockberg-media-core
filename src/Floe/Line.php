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

namespace Blockberg\Media\Floe;

use Blockberg\Media\Exception\FloeException;

/** One line below a question, with or without a link. */
final readonly class Line
{
    /** http(s) with a host, or a path of the same site. `//host`, `/\host` and `/<tab>/host` lead to another site. */
    private const ADDRESS = '~^(?:https?://(?=(?:[^/?#@]*@)?+[^/?#@:])|/(?!/))[^\\\\\x{00}-\x{20}\x{7F}-\x{A0}]*\z~iu';

    /**
     * @param string|null $url `https://…`, `http://…`, or a path of the same site such as `/pages/12`
     *
     * @throws FloeException
     */
    public function __construct(
        public string $text,
        public ?string $url = null,
    ) {
        if ($url !== null && preg_match(self::ADDRESS, $url) !== 1) {
            throw new FloeException('The address of a line has to start with "https://", "http://" or a single "/", without spaces or "\\".');
        }
    }
}
