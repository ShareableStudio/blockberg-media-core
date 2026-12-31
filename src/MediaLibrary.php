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

use Blockberg\Media\Action\Browse\ShowSettings;
use Blockberg\Media\Details\DataDetailsStore;
use Blockberg\Media\Details\JsonDetailsStore;
use Blockberg\Media\Exception\AccessDeniedException;
use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Exception\CsrfException;
use Blockberg\Media\Exception\MediaException;
use Blockberg\Media\Floe\Floe;
use Blockberg\Media\Floe\StoresData;
use Blockberg\Media\Floe\StoresFiles;
use Blockberg\Media\Http\AppPage;
use Blockberg\Media\Http\Assets;
use Blockberg\Media\Http\Input;
use Blockberg\Media\Http\Responder;
use Blockberg\Media\Http\Router;
use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Image\ImageSizes;
use Blockberg\Media\Image\ImagickDriver;
use Blockberg\Media\Image\Thumbnails;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Names;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Security\Csrf;
use Blockberg\Media\Security\CurlFetcher;
use Blockberg\Media\Security\FileTypeGuard;
use Blockberg\Media\Security\SessionCsrf;
use Blockberg\Media\Security\UrlDownload;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Storage\PrivateFiles;
use Blockberg\Media\Storage\Storage;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The media library: answers the requests of its screens, its picker, and any other client of its API.
 *
 *     (new MediaLibrary(new Config(folder: …, url: …, access: …)))->run();
 */
final class MediaLibrary implements RequestHandlerInterface
{
    private const CHUNK_BYTES = 1048576;

    private readonly Csrf $csrf;
    private readonly ActionRunner $runner;
    private readonly Names $names;
    private readonly Assets $assets;
    private readonly AppPage $page;
    private bool $releasesSession = false;

    public function __construct(Config $config)
    {
        $this->csrf = $config->csrf ?? new SessionCsrf();
        $this->names = new Names($config->floes);
        $this->assets = new Assets(dirname(__DIR__) . '/dist');
        $this->page = new AppPage($this->assets, $config->url, $config->styles, $config->title, $config->logo, $config->locale);
        $this->runner = new ActionRunner($config->access, function () use ($config): Services {
            $this->releaseSession();

            return self::services($config);
        });
    }

    /** The token every POST has to send, in the header `X-CSRF-Token` or the field `_token`. */
    public function csrfToken(): string
    {
        return $this->csrf->token();
    }

    /**
     * Answers a request. An error that is not the user's, such as a full disk, is thrown: a framework logs it and
     * shows its own page.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $route = $request->getQueryParams()['r'] ?? '';
        $route = is_string($route) ? $route : '';
        $method = Router::method($route);
        if ($method === null) {
            return Responder::json(['error' => 'There is no such route.', 'code' => 'not_found'], 404);
        }
        if ($request->getMethod() !== $method) {
            return Responder::json(['error' => 'This needs ' . $method . '.', 'code' => 'method'], 405)->withHeader('Allow', $method);
        }

        if (in_array($route, Router::SCREENS, true)) {
            return $this->screen($route, $request);
        }

        try {
            $input = new Input($request);
            if ($method === 'POST') {
                $this->checkCsrf($request, $input);
            }

            $result = $this->runner->run(Router::action($route, $input, $this->names));
        } catch (MediaException $error) {
            return Responder::error($error);
        }

        if ($result instanceof Library\FileContent) {
            return Responder::file($result);
        }

        return Responder::json($route === 'config' ? $result + ['csrfToken' => $this->csrf->token()] : $result);
    }

    /** For plain PHP: reads the request from PHP, answers it and sends the answer. */
    public function run(): void
    {
        try {
            $factory = new Psr17Factory();
            $request = (new ServerRequestCreator($factory, $factory, $factory, $factory))->fromGlobals();
            // The settings and the page still need the session, for the token.
            $this->releasesSession = !in_array($request->getQueryParams()['r'] ?? '', ['config', 'app'], true);
            $response = $this->handle($request);
        } catch (\Throwable $error) {
            error_log('Blockberg Media: ' . $error);
            $response = Responder::json(['error' => 'Something went wrong. The error log of the server says what.', 'code' => 'server'], 500);
        }

        http_response_code($response->getStatusCode());
        foreach ($response->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                header($name . ': ' . $value);
            }
        }

        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        while (!$body->eof()) {
            echo $body->read(self::CHUNK_BYTES);
            flush();
        }
    }

    /**
     * PHP lets one request at a time use a session. Without this, the thumbnails of a folder are made one after the
     * other, and a click waits for all of them. Called when the token and the permission were checked; the values in
     * `$_SESSION` stay readable. In a framework the session is not ours to close.
     */
    private function releaseSession(): void
    {
        if ($this->releasesSession && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /** The page of the screens and the files it loads. The page needs the permission to view, the files none. */
    private function screen(string $route, ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        if ($route === 'app') {
            try {
                $this->runner->run(new ShowSettings());
            } catch (AccessDeniedException $error) {
                return $this->page->refuse($error->getMessage());
            }

            return $this->page->show($query);
        }

        $name = $route === 'asset' ? $query['name'] ?? '' : $route;

        return $this->assets->respond(is_string($name) ? $name : '', $request->getHeaderLine('If-None-Match'))
            ?? Responder::json(['error' => 'There is no such file.', 'code' => 'not_found'], 404);
    }

    private function checkCsrf(ServerRequestInterface $request, Input $input): void
    {
        $token = $request->getHeaderLine('X-CSRF-Token');
        if (!$this->csrf->check($token === '' ? $input->token() : $token)) {
            throw new CsrfException('The page is too old, or the request did not come from it. Reload the page.');
        }
    }

    private static function services(Config $config): Services
    {
        $files = self::floe($config, StoresData::class)?->dataStorage() ?? self::privateFiles($config);
        $storage = self::storage($config);
        $images = $config->images ?? self::imageDriver();

        return new Services(
            $config,
            $storage,
            $config->details ?? ($files instanceof PrivateFiles ? new JsonDetailsStore($files) : new DataDetailsStore($files)),
            new FileTypeGuard($config->extensions, $config->allowSvg, $config->maxPixels, $config->moreTypes),
            new UrlDownload(new UrlGuard(), new CurlFetcher()),
            $images,
            new Thumbnails($files, $images),
            $config->access,
            // On this server opening a picture is as fast as looking its size up.
            self::floe($config, StoresFiles::class) === null ? null : new ImageSizes($files),
        );
    }

    private static function privateFiles(Config $config): PrivateFiles
    {
        // Now, not after the first file was changed.
        if ($config->dataFolder === '' && self::floe($config, StoresFiles::class) !== null) {
            throw new ConfigException('Thumbnails and texts need a place: give "dataFolder", a folder nobody can open in a browser.');
        }

        return new PrivateFiles($config->dataFolder);
    }

    private static function storage(Config $config): Storage
    {
        return $config->storage ?? self::floe($config, StoresFiles::class)?->storage() ?? new LocalStorage($config->folder);
    }

    /**
     * The floe that takes this part. Config made sure that there is one at most.
     *
     * @template T of Floe
     *
     * @param class-string<T> $part
     *
     * @return T|null
     */
    private static function floe(Config $config, string $part): ?Floe
    {
        foreach ($config->floes as $floe) {
            if ($floe instanceof $part) {
                return $floe;
            }
        }

        return null;
    }

    private static function imageDriver(): ?ImageDriver
    {
        return match (true) {
            GdDriver::isAvailable() => new GdDriver(),
            ImagickDriver::isAvailable() => new ImagickDriver(),
            default => null,
        };
    }
}
