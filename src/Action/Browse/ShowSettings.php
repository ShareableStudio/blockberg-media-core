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

namespace Blockberg\Media\Action\Browse;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class ShowSettings implements Action
{
    public function needs(): array
    {
        return [[Permission::View, StoragePath::root()]];
    }

    /**
     * @return array<string, mixed>
     */
    public function run(Services $services): array
    {
        $types = [];
        $editable = [];
        foreach ($services->types->types() as $extension => $type) {
            $types[$type->kind][] = $extension;
            if ($type->isRaster() && $services->images?->supports($type->mime) === true) {
                $editable[] = $type->mime;
            }
        }

        return [
            'types' => $types,
            'editable' => array_values(array_unique($editable)),
            'maxBytes' => $this->maxBytes($services->config->maxBytes),
            'uploadFromUrl' => $services->config->allowUrl,
            'slugNames' => $services->config->slugNames,
        ];
    }

    /** What PHP itself lets through, when that is less. */
    private function maxBytes(int $configured): int
    {
        $limits = array_filter([
            ini_parse_quantity((string) ini_get('upload_max_filesize')),
            ini_parse_quantity((string) ini_get('post_max_size')),
        ], fn (int $limit): bool => $limit > 0);

        return min($configured, ...$limits);
    }
}
