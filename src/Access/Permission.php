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

namespace Blockberg\Media\Access;

enum Permission
{
    case View;
    case Upload;
    case CreateFolder;
    case Rename;
    case Move;
    case Copy;
    case Delete;
    case EditImage;
    case EditDetails;
}
