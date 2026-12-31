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

namespace Blockberg\Media\Http;

use Blockberg\Media\Exception\AccessDeniedException;
use Blockberg\Media\Exception\ConfirmationException;
use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\CsrfException;
use Blockberg\Media\Exception\DisabledException;
use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\FileTypeException;
use Blockberg\Media\Exception\MediaException;
use Blockberg\Media\Exception\NotFoundException;
use Blockberg\Media\Exception\RefusedException;
use Blockberg\Media\Library\FileContent;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use Psr\Http\Message\ResponseInterface;

/** @internal */
final class Responder
{
    /** A browser must never take an answer for a page of the application, whatever is in it. */
    public const SAFE_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; sandbox",
    ];

    public static function json(mixed $data, int $status = 200): ResponseInterface
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return new Response($status, self::SAFE_HEADERS + [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ], $json);
    }

    public static function file(FileContent $file): ResponseInterface
    {
        $headers = self::SAFE_HEADERS + [
            'Content-Type' => $file->mime,
            'Content-Length' => (string) $file->size,
            'Cache-Control' => $file->downloadName === null ? 'private, max-age=86400' : 'private, no-store',
        ];
        if ($file->downloadName !== null) {
            $headers['Content-Disposition'] = 'attachment; filename*=UTF-8\'\'' . rawurlencode($file->downloadName);
        }

        return new Response(200, $headers, Stream::create($file->content));
    }

    public static function error(MediaException $error): ResponseInterface
    {
        $status = match ($error::class) {
            AccessDeniedException::class, CsrfException::class, DisabledException::class => 403,
            NotFoundException::class => 404,
            ConflictException::class, RefusedException::class, ConfirmationException::class => 409,
            FileTooLargeException::class => 413,
            FileTypeException::class => 415,
            default => 422,
        };

        $questions = $error instanceof ConfirmationException ? ['questions' => $error->questions] : [];

        return self::json(['error' => $error->getMessage(), 'code' => $error->errorCode()] + $questions, $status);
    }
}
