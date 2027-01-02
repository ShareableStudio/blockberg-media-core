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

namespace Blockberg\Media\Details;

use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Storage\PrivateFiles;
use Blockberg\Media\Storage\StoragePath;

/** One JSON file for each folder, so the library needs no database. */
final class JsonDetailsStore implements ReadsManyDetails
{
    private const AREA = 'details';
    private const FILE = 'details.json';

    /** @internal Config creates it */
    public function __construct(
        private readonly PrivateFiles $files,
    ) {
    }

    public function get(StoragePath $file): Details
    {
        return $this->getMany([$file])[$file->value];
    }

    public function getMany(array $files): array
    {
        $folders = $details = [];
        foreach ($files as $file) {
            $folder = $file->parent();
            $entry = ($folders[$folder->value] ??= $this->load($folder))[$file->name()] ?? [];
            $details[$file->value] = new Details((string) ($entry['alt'] ?? ''), (string) ($entry['caption'] ?? ''));
        }

        return $details;
    }

    public function set(StoragePath $file, Details $details): void
    {
        $this->files->locked(fn () => $this->put($file, $details));
    }

    public function move(StoragePath $from, StoragePath $to): void
    {
        $this->files->locked(function () use ($from, $to): void {
            $details = $this->get($from);
            $this->put($from, new Details());
            $this->put($to, $details);
            if (!$this->files->isSamePlace(self::AREA, $from, $to)) {
                $this->forget($to);
            }
            $this->files->move(self::AREA, $from, $to);
        });
    }

    public function copy(StoragePath $from, StoragePath $to): void
    {
        $this->files->locked(function () use ($from, $to): void {
            $this->put($to, $this->get($from));
            $this->forget($to);
            $this->files->copy(self::AREA, $from, $to);
        });
    }

    public function delete(StoragePath $path): void
    {
        $this->files->locked(function () use ($path): void {
            $this->put($path, new Details());
            $this->files->delete(self::AREA, $path);
        });
    }

    /** What an earlier folder of this name left must not become the texts of this one. */
    private function forget(StoragePath $folder): void
    {
        $this->files->delete(self::AREA, $folder);
    }

    private function put(StoragePath $file, Details $details): void
    {
        $all = $before = $this->load($file->parent());
        $entry = array_filter(['alt' => $details->alt, 'caption' => $details->caption], fn (string $text): bool => $text !== '');
        if ($entry === []) {
            unset($all[$file->name()]);
        } else {
            $all[$file->name()] = $entry;
        }

        if ($all !== $before) {
            $json = json_encode((object) $all, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->files->write(self::AREA, $file->parent(), self::FILE, $json);
        }
    }

    /**
     * @return array<string, array{alt?: string, caption?: string}>
     */
    private function load(StoragePath $folder): array
    {
        $json = $this->files->read(self::AREA, $folder, self::FILE);
        if ($json === null) {
            return [];
        }

        try {
            $all = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            // Refused, not started again from nothing: the texts may still be rescued by hand.
            throw new StorageException(sprintf('The details of the folder "%s" are damaged.', $folder), 0, $error);
        }

        return is_array($all) ? $all : [];
    }
}
