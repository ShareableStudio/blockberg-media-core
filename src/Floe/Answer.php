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

/**
 * What a floe says before something is done: ask the user first, or refuse.
 *
 * The texts are plain text in the language of your users, not HTML. They are shown as they are.
 */
final readonly class Answer
{
    /**
     * @param list<Line> $lines
     */
    private function __construct(
        public bool $isRefusal,
        public string $text,
        public array $lines = [],
        public ?string $button = null,
    ) {
        if (trim($text) === '') {
            throw new FloeException('An answer needs a text.');
        }
    }

    /**
     * Goes on only after the user agreed.
     *
     * @param list<string|Line> $lines  more about it, such as the pages that use a file
     * @param string|null       $button what the button to go on says. Not used when there is more than one question
     */
    public static function ask(string $text, array $lines = [], ?string $button = null): self
    {
        $lines = array_map(static fn (string|Line $line): Line => is_string($line) ? new Line($line) : $line, array_values($lines));

        return new self(false, $text, $lines, $button === null || trim($button) === '' ? null : $button);
    }

    public static function refuse(string $text): self
    {
        return new self(true, $text);
    }
}
