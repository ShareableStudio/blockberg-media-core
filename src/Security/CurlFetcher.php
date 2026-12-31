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

namespace Blockberg\Media\Security;

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\UrlRefusedException;

/** @internal */
final class CurlFetcher implements HttpFetcher
{
    private const CONNECT_SECONDS = 5;
    private const TOTAL_SECONDS = 30;

    public function fetch(UrlTarget $target, $output, int $maxBytes): array
    {
        if (!extension_loaded('curl')) {
            throw new ConfigException('Uploading from a web address needs the PHP extension curl.');
        }

        $location = null;
        $name = null;
        $received = 0;
        $tooLarge = false;
        $wrongServer = false;

        $curl = curl_init($target->url);
        if ($curl === false) {
            throw new UrlRefusedException('The address can\'t be opened.');
        }

        $isV6 = str_contains($target->ip, ':');
        curl_setopt_array($curl, [
            // The address that was checked, not what DNS says now.
            CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $target->host, $target->port, $isV6 ? '[' . $target->ip . ']' : $target->ip)],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            // A proxy would connect for us, to wherever it likes.
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SECONDS,
            CURLOPT_TIMEOUT => self::TOTAL_SECONDS,
            CURLOPT_USERAGENT => 'BlockbergMedia',
            CURLOPT_HEADERFUNCTION => function (\CurlHandle $curl, string $line) use ($target, &$location, &$name, &$wrongServer): int {
                if (@inet_pton((string) curl_getinfo($curl, CURLINFO_PRIMARY_IP)) !== inet_pton($target->ip)) {
                    $wrongServer = true;

                    return 0;
                }
                if (preg_match('/^location:\s*(\S+)/i', $line, $match) === 1) {
                    $location = $match[1];
                }
                if (preg_match('/^content-disposition:.*filename="?([^";\r\n]+)/i', $line, $match) === 1) {
                    $name = $match[1];
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function (\CurlHandle $curl, string $chunk) use ($output, $maxBytes, &$received, &$tooLarge): int {
                $received += strlen($chunk);
                if ($received > $maxBytes) {
                    $tooLarge = true;

                    return 0;
                }

                return (int) fwrite($output, $chunk);
            },
        ]);

        $done = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($wrongServer) {
            throw new UrlRefusedException('This address is not on the public internet.');
        }
        if ($tooLarge) {
            throw new FileTooLargeException(sprintf('The file is larger than %s MB.', round($maxBytes / 1048576, 1)));
        }
        if ($done === false) {
            throw new UrlRefusedException('The server did not answer.');
        }

        return ['status' => $status, 'location' => $location, 'name' => $name];
    }
}
