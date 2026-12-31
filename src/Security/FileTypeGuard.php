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
use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\FileTypeException;
use Blockberg\Media\Exception\ImageException;
use Blockberg\Media\Image\ImageInfo;
use Blockberg\Media\Image\JpegMetadata;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\TemporaryFile;

/**
 * Decides which files may be in the library.
 *
 * @internal
 */
final class FileTypeGuard
{
    /**
     * Parts of a name that make some servers run the file, wherever they stand: Apache with AddHandler runs
     * `a.php.jpg`.
     */
    private const SCRIPT_PART = '/^(php\d*|phtml|phps|pht|phar|inc|cgi|fcgi|pl|py|pyc|rb|sh|bash|bat|cmd|com|exe|dll|msi|jar'
        . '|asp|aspx|ashx|asmx|cer|asa|cfm|jsp|jspx|jspf|shtml|shtm|stm|html?|xhtml|xht|js|mjs|hta|vbs|ps1|htaccess|config|ini)$/i';

    /**
     * The same, refused since 1.1 and for new names only: a file that was stored before stays in the library. With
     * `var` some servers send the page that is written in the file, with `asis` even its headers.
     */
    private const NEW_SCRIPT_PART = '/^(phtm|cshtml?|vbhtml?|cfc|cfml|lua|tcl|var|asis)$/i';

    private const PIECE_BYTES = 1048576;
    private const OVERLAP_BYTES = 64;

    /** @var array<string, FileType> by extension */
    private readonly array $types;

    /**
     * @param list<string>|null $extensions null for the types that are allowed by default
     * @param array<mixed>      $moreTypes  allowed beside them, see {@see MoreTypes}
     */
    public function __construct(
        ?array $extensions,
        private readonly bool $allowSvg,
        private readonly int $maxPixels,
        array $moreTypes = [],
    ) {
        $known = [];
        foreach (FileType::known() as $type) {
            foreach ($type->extensions as $extension) {
                $known[$extension] = $type;
            }
        }

        $more = MoreTypes::read($moreTypes, $known);
        $known += $more;

        $wanted = $extensions === null
            ? array_keys(array_filter($known, static fn (FileType $type): bool => $type->isDefault))
            : array_map('strtolower', $extensions);
        foreach ($wanted as $extension) {
            if (!isset($known[$extension])) {
                throw new ConfigException(sprintf(
                    'The file type "%s" is not known. Known are: %s.',
                    $extension,
                    implode(', ', array_keys($known)),
                ));
            }
        }

        if ($extensions !== null && in_array('svg', $wanted, true) && !$allowSvg) {
            throw new ConfigException('SVG files can hold scripts. To allow them, cleaned on upload, also set allowSvg: true.');
        }

        $types = array_intersect_key($known, array_flip($wanted)) + $more;
        if ($allowSvg) {
            $types['svg'] = $known['svg'];
        } else {
            unset($types['svg']);
        }
        $this->types = $types;
    }

    public static function isScript(string $extension): bool
    {
        return preg_match(self::SCRIPT_PART, $extension) === 1;
    }

    public static function isScriptForNewFiles(string $extension): bool
    {
        return preg_match(self::NEW_SCRIPT_PART, $extension) === 1;
    }

    /**
     * @return array<string, FileType> by extension
     */
    public function types(): array
    {
        return $this->types;
    }

    /** The type a file has by its name, or null when it does not belong in the library. */
    public function typeOf(StoragePath $file): ?FileType
    {
        return $this->hasScriptPart($file->name()) ? null : $this->types[$file->extension()] ?? null;
    }

    /**
     * @throws FileTypeException
     */
    public function checkFileName(StoragePath $file): FileType
    {
        if ($this->hasScriptPart($file->name()) || $this->hasScriptPart($file->name(), self::isScriptForNewFiles(...))) {
            throw new FileTypeException('A name with the extension of a script is not allowed.');
        }

        return $this->types[$file->extension()] ?? throw new FileTypeException(sprintf(
            'This type of file is not allowed. Allowed are: %s.',
            implode(', ', array_keys($this->types)),
        ));
    }

    /**
     * @throws FileTypeException
     */
    public function checkFolderName(string $name): void
    {
        if ($this->hasScriptPart($name)) {
            throw new FileTypeException('A name with the extension of a script is not allowed.');
        }
    }

    /** A new name must keep the type: renaming is no way around the check of the content. */
    public function checkRename(StoragePath $from, StoragePath $to): void
    {
        if ($this->checkFileName($to) !== $this->typeOf($from)) {
            throw new FileTypeException('The extension can\'t change to that of another type of file.');
        }
    }

    /**
     * Checks that the content is what the name says, and removes what should not be stored: the script in an SVG,
     * the place in a photo.
     *
     * @throws FileTypeException
     * @throws FileTooLargeException
     */
    public function checkContent(StoragePath $name, TemporaryFile $file): FileType
    {
        $type = $this->checkFileName($name);
        if ($file->size() === 0) {
            throw new FileTypeException('The file is empty.');
        }

        $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($file->path);
        if ($detected === false || !in_array($detected, $type->detected, true)) {
            throw new FileTypeException(sprintf('The content of the file is not that of a .%s file.', $name->extension()));
        }

        if (!$this->hasItsBytes($type, $file)) {
            throw new FileTypeException(sprintf('The content of the file is not that of a .%s file.', $name->extension()));
        }

        // Whatever the application calls it: a floe can hand it to an image driver, which relies on this check.
        if ($type->isRaster() || FileType::hasPixels($detected)) {
            $this->checkPixels($type, $file);
        }
        if ($type->mime === 'image/svg+xml') {
            $file->replace(SvgSanitizer::clean($file->content()));
        }
        // By the content: an application can declare JPEG under another name.
        if ($detected === 'image/jpeg') {
            try {
                $file->replace(JpegMetadata::clean($file->content()));
            } catch (ImageException $error) {
                throw new FileTypeException($error->getMessage(), 0, $error);
            }
        }

        return $type;
    }

    /** The usual extension for this content, when it is clear and allowed. */
    public function extensionOf(TemporaryFile $file): ?string
    {
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($file->path);
        $detected = $detected === 'image/apng' ? 'image/png' : $detected;
        foreach ($this->types as $extension => $type) {
            if ($type->mime === $detected || $type->detected[0] === $detected) {
                return $extension;
            }
        }

        return null;
    }

    /** What PHP finds is not always enough. Reads in pieces: a file may be larger than the memory. */
    private function hasItsBytes(FileType $type, TemporaryFile $file): bool
    {
        $handle = $file->open();
        try {
            $piece = (string) fread($handle, self::PIECE_BYTES);
            // A page or a drawing with a script, which PHP may call plain text. No server knows how to send every type
            // an application declares.
            if (!$type->isDefault && str_starts_with(ltrim($piece, "\xEF\xBB\xBF\xFE\xFF\0 \t\r\n\f"), '<')) {
                return false;
            }
            if ($type->starts !== [] && !self::matches($type->starts, static fn (string $bytes): bool => str_starts_with($piece, $bytes))) {
                return false;
            }

            $found = $type->contains === [];
            while (!$found && $piece !== '') {
                $found = self::matches($type->contains, static fn (string $bytes): bool => str_contains($piece, $bytes));
                $next = (string) fread($handle, self::PIECE_BYTES);
                // The end of the last piece again, for bytes that lie on the border.
                $piece = $next === '' ? '' : substr($piece, -self::OVERLAP_BYTES) . $next;
            }

            return $found;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param list<string>           $list
     * @param \Closure(string): bool $test
     */
    private static function matches(array $list, \Closure $test): bool
    {
        return array_filter($list, $test) !== [];
    }

    private function checkPixels(FileType $type, TemporaryFile $file): void
    {
        $info = ImageInfo::fromString($file->content());
        if ($info === null || !in_array($info->mime, [$type->mime, ...$type->detected], true)) {
            throw new FileTypeException('The picture can\'t be read.');
        }

        if ($info->pixels() > $this->maxPixels) {
            throw new FileTooLargeException(sprintf(
                'The picture has %s megapixels; at most %s are allowed.',
                round($info->pixels() / 1_000_000, 1),
                round($this->maxPixels / 1_000_000, 1),
            ));
        }
    }

    /**
     * @param (\Closure(string): bool)|null $test
     */
    private function hasScriptPart(string $name, ?\Closure $test = null): bool
    {
        $test ??= self::isScript(...);
        foreach (array_slice(explode('.', $name), 1) as $part) {
            if ($test(trim($part))) {
                return true;
            }
        }

        return false;
    }
}
