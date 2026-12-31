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

/** A kind of file the library knows. */
final class FileType
{
    /**
     * @param list<string> $extensions the first one is the usual one
     * @param string       $mime       what the file is sent and reported as
     * @param list<string> $detected   what PHP may find when it looks at the content
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $extensions,
        public readonly string $mime,
        public readonly array $detected,
    ) {
    }

    /** Whether it is a picture made of pixels, so with a size, a thumbnail and an editor. */
    public function isRaster(): bool
    {
        return $this->kind === 'image' && $this->mime !== 'image/svg+xml';
    }

    /**
     * @return list<self>
     */
    public static function known(): array
    {
        $office = ['application/zip', 'application/octet-stream'];
        $word = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        $excel = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        $powerPoint = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';
        $text = 'application/vnd.oasis.opendocument.text';
        $sheet = 'application/vnd.oasis.opendocument.spreadsheet';
        $slides = 'application/vnd.oasis.opendocument.presentation';

        return [
            new self('image', ['jpg', 'jpeg'], 'image/jpeg', ['image/jpeg']),
            new self('image', ['png'], 'image/png', ['image/png']),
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
            new self('document', ['docx'], $word, [$word, ...$office]),
            new self('document', ['xlsx'], $excel, [$excel, ...$office]),
            new self('document', ['pptx'], $powerPoint, [$powerPoint, ...$office]),
            new self('document', ['odt'], $text, [$text]),
            new self('document', ['ods'], $sheet, [$sheet]),
            new self('document', ['odp'], $slides, [$slides]),
        ];
    }
}
