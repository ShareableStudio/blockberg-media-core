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

/**
 * A kind of file the library knows.
 *
 * @internal
 */
final class FileType
{
    /**
     * @param list<string> $extensions the first one is the usual one
     * @param string       $mime       what the file is sent and reported as
     * @param list<string> $detected   what PHP may find when it looks at the content
     * @param list<string> $starts     the first bytes, one of these; empty when PHP tells the type well enough
     * @param list<string> $contains   bytes that have to be somewhere in the file, one of these
     * @param bool         $isDefault  whether it is allowed without being named in `Config`
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $extensions,
        public readonly string $mime,
        public readonly array $detected,
        public readonly array $starts = [],
        public readonly array $contains = [],
        public readonly bool $isDefault = true,
    ) {
    }

    /**
     * Whether it is a picture made of pixels, so with a size, a thumbnail and an editor. The MIME type decides, also when
     * an application declares it as a document.
     */
    public function isRaster(): bool
    {
        return self::hasPixels($this->mime) || ($this->kind === 'image' && $this->mime !== 'image/svg+xml');
    }

    /** The pictures the library knows, among them all that its image drivers can open. */
    public static function hasPixels(string $mime): bool
    {
        return in_array($mime, ['image/jpeg', 'image/png', 'image/apng', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'image/x-ms-bmp'], true);
    }

    /**
     * Every type the library knows by itself, also those that are off until `Config` names them. Types that an
     * application declares with `moreTypes` are not among them.
     *
     * @return list<self>
     */
    public static function known(): array
    {
        // Some systems know Office files only as "data". They are all ZIP files.
        $zip = ["PK\x03\x04"];
        $office = ['application/zip', 'application/octet-stream'];
        $word = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        $excel = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        $powerPoint = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';
        $text = 'application/vnd.oasis.opendocument.text';
        $sheet = 'application/vnd.oasis.opendocument.spreadsheet';
        $slides = 'application/vnd.oasis.opendocument.presentation';
        // The old Office files, and installers of Windows, are all the same kind of container, and PHP can't always
        // tell them apart. The name of the main part in it, in UTF-16, can.
        $container = ["\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"];
        $oldOffice = ['application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office', 'application/octet-stream'];
        $part = static fn (string $name): string => implode("\0", str_split($name)) . "\0";

        return [
            new self('image', ['jpg', 'jpeg'], 'image/jpeg', ['image/jpeg']),
            // The second one is a moving PNG, since PHP 8.6.
            new self('image', ['png'], 'image/png', ['image/png', 'image/apng']),
            new self('image', ['gif'], 'image/gif', ['image/gif']),
            new self('image', ['webp'], 'image/webp', ['image/webp']),
            new self('image', ['avif'], 'image/avif', ['image/avif']),
            new self('image', ['svg'], 'image/svg+xml', ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain', 'text/html']),
            new self('video', ['mp4', 'm4v'], 'video/mp4', ['video/mp4', 'video/x-m4v']),
            new self('video', ['webm'], 'video/webm', ['video/webm']),
            new self('video', ['mov'], 'video/quicktime', ['video/quicktime']),
            new self('audio', ['mp3'], 'audio/mpeg', ['audio/mpeg']),
            new self('audio', ['m4a'], 'audio/mp4', ['audio/mp4', 'audio/x-m4a', 'video/mp4']),
            new self('audio', ['ogg'], 'audio/ogg', ['audio/ogg', 'application/ogg']),
            new self('audio', ['wav'], 'audio/wav', ['audio/wav', 'audio/x-wav']),
            new self('document', ['pdf'], 'application/pdf', ['application/pdf']),
            new self('document', ['txt'], 'text/plain', ['text/plain']),
            new self('document', ['csv'], 'text/csv', ['text/csv', 'text/plain', 'application/csv']),
            new self('document', ['docx'], $word, [$word, ...$office], $zip),
            new self('document', ['xlsx'], $excel, [$excel, ...$office], $zip),
            new self('document', ['pptx'], $powerPoint, [$powerPoint, ...$office], $zip),
            new self('document', ['odt'], $text, [$text]),
            new self('document', ['ods'], $sheet, [$sheet]),
            new self('document', ['odp'], $slides, [$slides]),
            new self('document', ['doc'], 'application/msword', ['application/msword', ...$oldOffice], $container, [$part('WordDocument')], false),
            new self('document', ['xls'], 'application/vnd.ms-excel', ['application/vnd.ms-excel', ...$oldOffice], $container, [$part('Workbook'), $part('Book')], false),
            new self('document', ['ppt'], 'application/vnd.ms-powerpoint', ['application/vnd.ms-powerpoint', ...$oldOffice], $container, [$part('PowerPoint Document')], false),
            new self('document', ['rtf'], 'application/rtf', ['text/rtf', 'application/rtf'], isDefault: false),
            new self('document', ['zip'], 'application/zip', ['application/zip'], isDefault: false),
            new self('document', ['rar'], 'application/vnd.rar', ['application/x-rar', 'application/vnd.rar'], isDefault: false),
            new self('document', ['7z'], 'application/x-7z-compressed', ['application/x-7z-compressed'], isDefault: false),
            new self('image', ['bmp'], 'image/bmp', ['image/x-ms-bmp', 'image/bmp'], isDefault: false),
        ];
    }
}
