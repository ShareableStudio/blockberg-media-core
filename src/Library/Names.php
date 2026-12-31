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

namespace Blockberg\Media\Library;

use Blockberg\Media\Floe\Floe;
use Blockberg\Media\Floe\NamesItems;

/**
 * Asks the floes how something new is called.
 *
 * @internal
 */
final class Names
{
    /** @var list<NamesItems> */
    private readonly array $floes;

    /**
     * @param list<Floe> $floes
     */
    public function __construct(array $floes = [])
    {
        $this->floes = array_values(array_filter($floes, static fn (Floe $floe): bool => $floe instanceof NamesItems));
    }

    public function file(string $name): string
    {
        foreach ($this->floes as $floe) {
            $name = $floe->fileName($name);
        }

        return $name;
    }

    public function folder(string $name): string
    {
        foreach ($this->floes as $floe) {
            $name = $floe->folderName($name);
        }

        return $name;
    }
}
