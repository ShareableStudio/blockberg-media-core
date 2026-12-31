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

namespace Blockberg\Media;

use Blockberg\Media\Access\Access;
use Blockberg\Media\Access\CallbackAccess;
use Blockberg\Media\Access\DenyAll;
use Blockberg\Media\Details\DetailsStore;
use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Floe\Floe;
use Blockberg\Media\Floe\SlugNames;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Security\Csrf;
use Blockberg\Media\Storage\Storage;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * How a library is set up. Made for each request, so the folder can be one for each user.
 */
final class Config
{
    public readonly string $url;
    public readonly Access $access;
    public readonly string $dataFolder;

    /** @var list<Floe> with SlugNames, also when it was switched on with `slugNames` */
    public readonly array $floes;

    /** Whether new names are written for clean addresses, by the option or by the floe. */
    public readonly bool $slugNames;

    /**
     * @param string                    $folder       full path of the folder with the files
     * @param string                    $url          address of that folder, such as `/uploads`
     * @param Access|\Closure|null      $access       who may do what; a function returns true to allow. Without it
     *                                                everything is refused
     * @param list<string>|null         $extensions   allowed file types; null for all known ones but SVG
     * @param bool                      $allowSvg     SVG files are cleaned on upload
     * @param bool                      $allowUrl     upload from a web address
     * @param bool                      $slugNames    new names are written as `anh-dep.jpg`, for clean addresses: on
     *                                                upload, for a new folder, and when renaming. The same as the
     *                                                floe SlugNames, after the others
     * @param int                       $maxBytes     largest file
     * @param int                       $maxPixels    largest picture, width × height
     * @param string|null               $dataFolder   where thumbnails and texts are kept; by default a closed folder
     *                                                `.blockberg` in $folder
     * @param Storage|null              $storage      instead of the files on this server
     * @param DetailsStore|null         $details      instead of JSON files, for example a database
     * @param Csrf|null                 $csrf         instead of a token in the PHP session
     * @param ImageDriver|null          $images       instead of GD or Imagick, whichever is there
     * @param EventDispatcherInterface|null $events   receives the events of `Blockberg\Media\Event`
     * @param list<Floe>              $floes      see `Blockberg\Media\Floe`; they run in this order
     */
    public function __construct(
        public readonly string $folder,
        string $url,
        Access|\Closure|null $access = null,
        public readonly ?array $extensions = null,
        public readonly bool $allowSvg = false,
        public readonly bool $allowUrl = false,
        public readonly int $maxBytes = 20 * 1024 * 1024,
        public readonly int $maxPixels = 40_000_000,
        ?string $dataFolder = null,
        public readonly ?Storage $storage = null,
        public readonly ?DetailsStore $details = null,
        public readonly ?Csrf $csrf = null,
        public readonly ?ImageDriver $images = null,
        public readonly ?EventDispatcherInterface $events = null,
        bool $slugNames = false,
        array $floes = [],
    ) {
        if (preg_match('#^(/|https?://)#i', $url) !== 1) {
            throw new ConfigException(sprintf('The address "%s" has to start with "/", "http://" or "https://".', $url));
        }
        if ($maxBytes < 1 || $maxPixels < 1) {
            throw new ConfigException('maxBytes and maxPixels have to be at least 1.');
        }

        $hasSlugNames = false;
        foreach ($floes as $floe) {
            if (!$floe instanceof Floe) {
                throw new ConfigException(sprintf('A floe has to be an object that implements %s, not %s.', Floe::class, get_debug_type($floe)));
            }
            $hasSlugNames = $hasSlugNames || $floe instanceof SlugNames;
        }
        if ($slugNames && !$hasSlugNames) {
            $floes[] = new SlugNames();
        }

        $this->floes = array_values($floes);
        $this->slugNames = $slugNames || $hasSlugNames;
        $this->url = rtrim($url, '/');
        $this->access = $access instanceof \Closure ? new CallbackAccess($access) : $access ?? new DenyAll();
        $this->dataFolder = $dataFolder ?? rtrim($folder, '/\\') . '/.blockberg';
    }
}
