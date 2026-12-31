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

use Blockberg\Media\Action\Browse\DownloadFile;
use Blockberg\Media\Action\Browse\ListFolders;
use Blockberg\Media\Action\Browse\ListItems;
use Blockberg\Media\Action\Browse\ShowSettings;
use Blockberg\Media\Action\Folder\CreateFolder;
use Blockberg\Media\Action\Image\EditImage;
use Blockberg\Media\Action\Image\ShowThumbnail;
use Blockberg\Media\Action\Item\CopyItems;
use Blockberg\Media\Action\Item\DeleteItems;
use Blockberg\Media\Action\Item\MoveItems;
use Blockberg\Media\Action\Item\RenameItem;
use Blockberg\Media\Action\Item\UpdateDetails;
use Blockberg\Media\Action\Upload\UploadFile;
use Blockberg\Media\Action\Upload\UploadFromUrl;
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Image\Box;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\Names;

/**
 * The value of `r` to a method and an action.
 *
 * @internal
 */
final class Router
{
    /** Answered without an action. */
    public const SCREENS = ['app', 'asset', 'picker.js'];

    private const METHODS = [
        'config' => 'GET',
        'items' => 'GET',
        'folders' => 'GET',
        'thumbnail' => 'GET',
        'download' => 'GET',
        'upload' => 'POST',
        'upload-url' => 'POST',
        'folder/create' => 'POST',
        'rename' => 'POST',
        'move' => 'POST',
        'copy' => 'POST',
        'delete' => 'POST',
        'details' => 'POST',
        'image/edit' => 'POST',
    ];

    /**
     * The routes of the API.
     *
     * @return list<string>
     */
    public static function routes(): array
    {
        return array_keys(self::METHODS);
    }

    public static function method(string $route): ?string
    {
        return self::METHODS[$route] ?? (in_array($route, self::SCREENS, true) ? 'GET' : null);
    }

    public static function action(string $route, Input $input, Names $names = new Names()): Action
    {
        return match ($route) {
            'config' => new ShowSettings(),
            'items' => new ListItems(
                $input->path('folder'),
                $input->text('search'),
                $input->texts('type'),
                $input->text('sort', 'name'),
                $input->flag('descending'),
                $input->number('page', 1),
                $input->number('perPage', 60),
            ),
            'folders' => new ListFolders($input->path('folder')),
            'thumbnail' => new ShowThumbnail($input->requiredPath('path'), $input->number('size', 320)),
            'download' => new DownloadFile($input->requiredPath('path')),
            'upload' => self::upload($input),
            'upload-url' => new UploadFromUrl($input->path('folder'), $input->text('url')),
            'folder/create' => new CreateFolder($input->path('folder'), $names->folder($input->text('name'))),
            'rename' => new RenameItem($input->requiredPath('path'), $input->text('name'), $names, $input->isConfirmed()),
            'move' => new MoveItems($input->paths('paths'), $input->path('target'), $input->isConfirmed()),
            'copy' => new CopyItems($input->paths('paths'), $input->path('target')),
            'delete' => new DeleteItems($input->paths('paths'), $input->isConfirmed()),
            'details' => new UpdateDetails($input->requiredPath('path'), $input->text('alt'), $input->text('caption')),
            'image/edit' => self::edit($input),
            default => throw new InvalidInputException('There is no such route.'),
        };
    }

    private static function upload(Input $input): UploadFile
    {
        $file = $input->file('file');
        $content = $file->getStream()->detach();
        if ($content === null) {
            throw new InvalidInputException('The file did not arrive completely. Try again.');
        }

        return new UploadFile($input->path('folder'), $file->getClientFilename() ?? '', $content);
    }

    private static function edit(Input $input): EditImage
    {
        $crop = $input->group('crop');
        $box = null;
        if ($crop !== null) {
            $side = fn (string $name): int => ($value = filter_var($crop[$name] ?? null, FILTER_VALIDATE_INT)) !== false
                ? $value
                : throw new InvalidInputException(sprintf('"crop.%s" is missing or not valid.', $name));
            $box = new Box($side('x'), $side('y'), $side('width'), $side('height'));
        }

        return new EditImage(
            $input->requiredPath('path'),
            new ImageEdit(
                $input->number('rotate', 0),
                $input->flag('flipHorizontal'),
                $input->flag('flipVertical'),
                $box,
                $input->has('maxWidth') ? $input->number('maxWidth') : null,
                $input->has('maxHeight') ? $input->number('maxHeight') : null,
            ),
            $input->flag('asCopy'),
            $input->isConfirmed(),
        );
    }
}
