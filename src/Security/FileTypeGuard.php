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

    /** @var array<string, FileType> by extension */
    private readonly array $types;

    /**
     * @param list<string>|null $extensions null for every known type but SVG
     */
    public function __construct(
        ?array $extensions,
        private readonly bool $allowSvg,
        private readonly int $maxPixels,
    ) {
        $known = [];
        foreach (FileType::known() as $type) {
            foreach ($type->extensions as $extension) {
                $known[$extension] = $type;
            }
        }

        $wanted = $extensions === null ? array_keys($known) : array_map('strtolower', $extensions);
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

        $types = array_intersect_key($known, array_flip($wanted));
        if ($allowSvg) {
            $types['svg'] = $known['svg'];
        } else {
            unset($types['svg']);
        }
        $this->types = $types;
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
        if ($this->hasScriptPart($file->name())) {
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

        // Some systems know Office files only as "data". They are all ZIP files.
        if ($detected === 'application/octet-stream' && !str_starts_with($file->content(), "PK\x03\x04")) {
            throw new FileTypeException(sprintf('The content of the file is not that of a .%s file.', $name->extension()));
        }

        if ($type->isRaster()) {
            $this->checkPixels($type, $file);
        }
        if ($type->mime === 'image/svg+xml') {
            $file->replace(SvgSanitizer::clean($file->content()));
        }
        if ($type->mime === 'image/jpeg') {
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
        foreach ($this->types as $extension => $type) {
            if ($type->mime === $detected) {
                return $extension;
            }
        }

        return null;
    }

    private function checkPixels(FileType $type, TemporaryFile $file): void
    {
        $info = ImageInfo::fromString($file->content());
        if ($info === null || $info->mime !== $type->mime) {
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

    private function hasScriptPart(string $name): bool
    {
        foreach (array_slice(explode('.', $name), 1) as $part) {
            if (preg_match(self::SCRIPT_PART, trim($part)) === 1) {
                return true;
            }
        }

        return false;
    }
}
