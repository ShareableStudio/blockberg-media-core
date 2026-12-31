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

namespace Blockberg\Media\Action\Item;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Details\Details;
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\MediaFile;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;

/** @internal */
final class UpdateDetails implements Action
{
    private const MAX_LENGTH = 2000;

    public function __construct(
        public readonly StoragePath $file,
        public readonly string $alt,
        public readonly string $caption,
    ) {
        foreach ([$alt, $caption] as $text) {
            if (!mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > self::MAX_LENGTH) {
                throw new InvalidInputException(sprintf('A text can have at most %d characters.', self::MAX_LENGTH));
            }
        }
    }

    public function needs(): array
    {
        return [[Permission::EditDetails, $this->file]];
    }

    public function run(Services $services): MediaFile
    {
        $services->storedFile($this->file);
        $services->details->set($this->file, new Details(trim($this->alt), trim($this->caption)));

        return $services->describePath($this->file);
    }
}
