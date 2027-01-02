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

use Blockberg\Media\Exception\InvalidPathException;

/**
 * A path below the library's folder, such as `images/cat.jpg`. The library's folder itself is the empty path.
 *
 * It can't leave that folder, name a hidden file, or mean something else on another operating system: such a
 * path can't be created.
 */
final class StoragePath implements \Stringable
{
    private const MAX_NAME_BYTES = 200;
    private const MAX_PATH_BYTES = 1000;

    private function __construct(
        public readonly string $value,
    ) {
    }

    /**
     * @throws InvalidPathException
     */
    public static function from(string $path): self
    {
        if ($path === '') {
            return new self('');
        }

        if (strlen($path) > self::MAX_PATH_BYTES) {
            throw new InvalidPathException('The path is too long.');
        }

        foreach (explode('/', $path) as $name) {
            self::checkName($name);
        }

        return new self($path);
    }

    public static function root(): self
    {
        return new self('');
    }

    public static function tryFrom(string $path): ?self
    {
        try {
            return self::from($path);
        } catch (InvalidPathException) {
            return null;
        }
    }

    /**
     * @throws InvalidPathException
     */
    public function child(string $name): self
    {
        self::checkName($name);

        return self::from($this->value === '' ? $name : $this->value . '/' . $name);
    }

    public function parent(): self
    {
        $slash = strrpos($this->value, '/');

        return new self($slash === false ? '' : substr($this->value, 0, $slash));
    }

    public function name(): string
    {
        $slash = strrpos($this->value, '/');

        return $slash === false ? $this->value : substr($this->value, $slash + 1);
    }

    /** Lower case, without the dot; empty when there is none. */
    public function extension(): string
    {
        $dot = strrpos($this->name(), '.');

        return $dot === false ? '' : strtolower(substr($this->name(), $dot + 1));
    }

    public function isRoot(): bool
    {
        return $this->value === '';
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /** Whether a disk that ignores case takes both for the same: `Ảnh` and `ảnh` too, which strcasecmp() tells apart. */
    public function equalsIgnoringCase(self $other): bool
    {
        return mb_strtolower($this->value, 'UTF-8') === mb_strtolower($other->value, 'UTF-8');
    }

    /** Whether this is the folder itself, or something in it at any depth. */
    public function isWithin(self $folder): bool
    {
        return $folder->isRoot() || $this->equals($folder) || str_starts_with($this->value, $folder->value . '/');
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function checkName(string $name): void
    {
        if ($name === '') {
            throw new InvalidPathException('A name can\'t be empty.');
        }

        if (strlen($name) > self::MAX_NAME_BYTES) {
            throw new InvalidPathException('The name is too long.');
        }

        // \p{C} covers control characters and the invisible ones that turn the reading direction around.
        if (preg_match('/[\p{C}\\\\\/:*?"<>|]/u', $name) !== 0) {
            throw new InvalidPathException('The name has a character that is not allowed.');
        }

        // A dot in front hides a file, and is how `.`, `..` and `.htaccess` start.
        // Windows drops dots and spaces at the end, so `a.php.` would become `a.php`.
        if ($name[0] === '.' || $name !== trim($name, ' ') || str_ends_with($name, '.')) {
            throw new InvalidPathException('A name can\'t start with a dot, end with one, or have a space around it.');
        }

        if (preg_match('/^(con|prn|aux|nul|com[0-9]|lpt[0-9])\s*(\.|$)/i', $name) === 1) {
            throw new InvalidPathException('The name is reserved on Windows.');
        }
    }
}
