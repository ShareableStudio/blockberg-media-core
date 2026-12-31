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
use Blockberg\Media\Floe\StoresData;
use Blockberg\Media\Floe\StoresFiles;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Security\Csrf;
use Blockberg\Media\Storage\Storage;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * How a library is set up. Made for each request, so the folder can be one for each user.
 */
final class Config
{
    /**
     * The languages of the screens.
     *
     * @internal
     */
    public const LOCALES = ['en', 'vi'];

    public readonly string $url;
    public readonly Access $access;
    public readonly string $dataFolder;

    /** @var list<Floe> with SlugNames, also when it was switched on with `slugNames` */
    public readonly array $floes;

    /** @var list<string> */
    public readonly array $styles;

    /** Whether new names are written for clean addresses, by the option or by the floe. */
    public readonly bool $slugNames;

    /**
     * @param string                    $folder       full path of the folder with the files
     * @param string                    $url          address of that folder, such as `/uploads`
     * @param Access|\Closure|null      $access       who may do what; a function returns true to allow. Without it
     *                                                everything is refused
     * @param list<string>|null         $extensions   allowed file types; null for the usual ones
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
     * @param array<int|string, mixed>  $moreTypes    file types allowed beside the others: `['doc', 'zip']`, or a type of
     *                                                your own, `['dwg' => ['mime' => 'image/vnd.dwg']]`
     * @param list<string>              $styles       stylesheets of the application, loaded after ours: paths on the
     *                                                same site, such as `/css/media.css`
     * @param string|null               $title        instead of the name of the library; empty for no heading
     * @param string|null               $logo         a picture before the title: a path on the same site, or an address
     *                                                on the server of $url
     * @param string|null               $locale       `en` or `vi`: fixes the language, without a button to change it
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
        public readonly array $moreTypes = [],
        array $styles = [],
        public readonly ?string $title = null,
        public readonly ?string $logo = null,
        public readonly ?string $locale = null,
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

        foreach ($styles as $style) {
            if (!is_string($style) || !self::isLocalPath($style)) {
                throw new ConfigException(sprintf('A stylesheet has to be on the same site: a path that starts with one "/", not "%s".', is_string($style) ? $style : get_debug_type($style)));
            }
        }
        if ($logo !== null && !self::isLocalPath($logo) && !self::isOnServerOf($url, $logo)) {
            throw new ConfigException(sprintf('The logo has to be a path that starts with one "/", or on the server of "url", not "%s".', $logo));
        }
        if ($locale !== null && !in_array($locale, self::LOCALES, true)) {
            throw new ConfigException(sprintf('The locale has to be one of %s, not "%s".', implode(', ', self::LOCALES), $locale));
        }

        $this->checkStorage($floes, $folder === '' && $dataFolder === null);

        $this->floes = array_values($floes);
        $this->styles = array_values($styles);
        $this->slugNames = $slugNames || $hasSlugNames;
        $this->url = rtrim($url, '/');
        $this->access = $access instanceof \Closure ? new CallbackAccess($access) : $access ?? new DenyAll();
        // With a floe for the files `folder` may be empty, and `/.blockberg` would be at the root of the disk.
        $this->dataFolder = $dataFolder ?? ($folder === '' && $this->storesFiles($floes) ? '' : rtrim($folder, '/\\') . '/.blockberg');
    }

    /**
     * The scheme, name and port of an address such as `https://cdn.example.com/uploads`; empty for a path.
     *
     * @internal
     */
    public static function originOf(string $url): string
    {
        return preg_match('#^https?://[a-z0-9.\-]+(:\d+)?(?=/|$)#iD', $url, $origin) === 1 ? $origin[0] : '';
    }

    /** Browsers read "//name", "/\name" and a tab between the two slashes as another site. */
    private static function isLocalPath(string $path): bool
    {
        return preg_match('#^/(?!/)[^\\\\\x00-\x1f\x7f]*$#D', $path) === 1;
    }

    private static function isOnServerOf(string $url, string $address): bool
    {
        $origin = self::originOf($address);

        return $origin !== ''
            && strcasecmp($origin, self::originOf($url)) === 0
            && self::isLocalPath('/' . ltrim(substr($address, strlen($origin)), '/'));
    }

    /**
     * @param array<Floe> $floes
     */
    private function checkStorage(array $floes, bool $hasNoDataFolder): void
    {
        $data = array_filter($floes, static fn (Floe $floe): bool => $floe instanceof StoresData);

        $files = array_filter($floes, static fn (Floe $floe): bool => $floe instanceof StoresFiles);
        if (count($files) + ($this->storage === null ? 0 : 1) > 1) {
            throw new ConfigException('The files can be in one place only: give one floe that stores files, or "storage".');
        }
        if (count($data) > 1) {
            throw new ConfigException('Only one floe can store the data of the library.');
        }
        if ($files !== [] && $data === [] && $hasNoDataFolder) {
            throw new ConfigException('Thumbnails and texts need a place: give "dataFolder", a folder nobody can open in a browser.');
        }
    }

    /**
     * @param array<Floe> $floes
     */
    private function storesFiles(array $floes): bool
    {
        foreach ($floes as $floe) {
            if ($floe instanceof StoresFiles) {
                return true;
            }
        }

        return false;
    }
}
