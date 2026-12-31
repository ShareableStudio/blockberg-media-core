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

namespace Blockberg\Media\Floe;

use Blockberg\Media\Storage\StoragePath;

/** Asked before an uploaded file is stored, also one from a web address. It may refuse it, but not ask the user. */
interface BeforeUpload extends Floe
{
    /**
     * The permission and the content were checked.
     *
     * @param StoragePath $file with the name it will have
     * @param int         $size in bytes, as it will be stored
     *
     * @return Answer|null null to go on, or `Answer::refuse()`
     */
    public function beforeUpload(StoragePath $file, string $mime, int $size): ?Answer;
}
