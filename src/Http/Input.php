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

use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Storage\StoragePath;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Turns what a request carries into typed values. The body goes before the address.
 *
 * @internal
 */
final class Input
{
    /** @var array<array-key, mixed> */
    private readonly array $body;

    /** @var array<array-key, mixed> */
    private readonly array $values;

    public function __construct(
        private readonly ServerRequestInterface $request,
    ) {
        $this->body = $this->body();
        $this->values = $this->body + $request->getQueryParams();
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]) && $this->values[$name] !== '';
    }

    public function text(string $name, string $default = ''): string
    {
        $value = $this->values[$name] ?? $default;
        if (!is_string($value) && !is_int($value)) {
            throw $this->wrong($name);
        }

        return (string) $value;
    }

    /** The CSRF token, never from the address: that ends up in logs and in the Referer header. */
    public function token(): string
    {
        $token = $this->body['_token'] ?? '';

        return is_string($token) ? $token : '';
    }

    /** Whether the user agreed, never from the address: the screens keep theirs, and would agree to everything. */
    public function isConfirmed(): bool
    {
        return $this->toFlag('confirmed', $this->body['confirmed'] ?? false);
    }

    public function number(string $name, ?int $default = null): int
    {
        $value = filter_var($this->values[$name] ?? $default, FILTER_VALIDATE_INT);

        return $value === false ? throw $this->wrong($name) : $value;
    }

    public function flag(string $name): bool
    {
        return $this->toFlag($name, $this->values[$name] ?? false);
    }

    public function path(string $name): StoragePath
    {
        return StoragePath::from($this->text($name));
    }

    /** A path that has to be given: a forgotten field must not mean the main folder. */
    public function requiredPath(string $name): StoragePath
    {
        return $this->has($name) ? $this->path($name) : throw $this->wrong($name);
    }

    /**
     * @return list<string>
     */
    public function texts(string $name): array
    {
        $value = $this->values[$name] ?? [];
        $list = is_string($value) ? array_filter(explode(',', $value), fn (string $part): bool => $part !== '') : $value;
        if (!is_array($list) || array_filter($list, is_string(...)) !== $list) {
            throw $this->wrong($name);
        }

        return array_values($list);
    }

    /**
     * @return list<StoragePath>
     */
    public function paths(string $name): array
    {
        $value = $this->values[$name] ?? null;
        if (!is_array($value) || array_filter($value, is_string(...)) !== $value) {
            throw $this->wrong($name);
        }

        return array_map(StoragePath::from(...), array_values($value));
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function group(string $name): ?array
    {
        $value = $this->values[$name] ?? null;

        return $value === null || is_array($value) ? $value : throw $this->wrong($name);
    }

    public function file(string $name): UploadedFileInterface
    {
        $file = $this->request->getUploadedFiles()[$name] ?? null;
        if (!$file instanceof UploadedFileInterface) {
            // PHP throws the whole body away when it is over post_max_size.
            $length = (int) ($this->request->getServerParams()['CONTENT_LENGTH'] ?? 0);
            $limit = ini_parse_quantity((string) ini_get('post_max_size'));
            if ($limit > 0 && $length > $limit) {
                throw new FileTooLargeException('The file is larger than this server accepts.');
            }

            throw $this->wrong($name);
        }

        return match ($file->getError()) {
            UPLOAD_ERR_OK => $file,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => throw new FileTooLargeException('The file is larger than this server accepts.'),
            default => throw new InvalidInputException('The file did not arrive completely. Try again.'),
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(): array
    {
        if ($this->request->getMethod() !== 'POST') {
            return [];
        }

        if (!str_starts_with(strtolower($this->request->getHeaderLine('Content-Type')), 'application/json')) {
            $body = $this->request->getParsedBody();

            return is_array($body) ? $body : [];
        }

        try {
            $body = json_decode((string) $this->request->getBody(), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new InvalidInputException('The request is not valid JSON.', 0, $error);
        }

        return is_array($body) ? $body : throw new InvalidInputException('The request has to be a JSON object.');
    }

    private function toFlag(string $name, mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? throw $this->wrong($name);
    }

    private function wrong(string $name): InvalidInputException
    {
        return new InvalidInputException(sprintf('"%s" is missing or not valid.', $name));
    }
}
