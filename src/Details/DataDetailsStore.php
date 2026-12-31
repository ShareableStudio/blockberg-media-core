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
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\StoragePath;

/**
 * Alt texts and captions in the data storage of a floe. Each file has an entry of its own, so two requests never
 * change the same one and nobody has to wait: such a storage may have no lock, and limit how often one entry is written.
 *
 * @internal
 */
final class DataDetailsStore implements ReadsManyDetails
{
    private const AREA = 'details';
    private const NAME = 'details.json';

    public function __construct(
        private readonly DataStorage $data,
    ) {
    }

    public function get(StoragePath $file): Details
    {
        return $this->getMany([$file])[$file->value];
    }

    public function getMany(array $files): array
    {
        $details = [];
        $entries = $files === [] ? [] : $this->data->readMany(self::AREA, $files, self::NAME);
        foreach ($files as $file) {
            $details[$file->value] = $this->parse($file, $entries[$file->value] ?? null);
        }

        return $details;
    }

    public function set(StoragePath $file, Details $details): void
    {
        if ($details->alt === '' && $details->caption === '') {
            $this->data->delete(self::AREA, $file);

            return;
        }

        $json = json_encode(['alt' => $details->alt, 'caption' => $details->caption], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->data->write(self::AREA, $file, self::NAME, $json);
    }

    public function move(StoragePath $from, StoragePath $to): void
    {
        if (!$from->equals($to)) {
            // What an earlier file of this name left must not become the text of this one.
            $this->data->delete(self::AREA, $to);
            $this->data->move(self::AREA, $from, $to);
        }
    }

    public function copy(StoragePath $from, StoragePath $to): void
    {
        $this->data->delete(self::AREA, $to);
        $this->data->copy(self::AREA, $from, $to);
    }

    public function delete(StoragePath $path): void
    {
        $this->data->delete(self::AREA, $path);
    }

    private function parse(StoragePath $file, ?string $json): Details
    {
        if ($json === null) {
            return new Details();
        }

        $entry = json_decode($json, true);
        if (!is_array($entry)) {
            throw new StorageException(sprintf('The details of "%s" are damaged.', $file));
        }

        return new Details((string) ($entry['alt'] ?? ''), (string) ($entry['caption'] ?? ''));
    }
}
