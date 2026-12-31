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

use Blockberg\Media\Exception\UrlRefusedException;

/**
 * Lets only addresses on the public internet through, so nobody can use the server to look into its own network.
 *
 * @internal
 */
final class UrlGuard
{
    /** Everything that is not the public internet, although some of it looks like it. */
    private const CLOSED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
        '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
        '224.0.0.0/4', '240.0.0.0/4',
    ];

    private const OPEN_V6 = '2000::/3';

    /** Inside the public range, but special, or a way to reach an IPv4 address. */
    private const CLOSED_V6 = ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20'];

    /** @var \Closure(string): list<string> */
    private readonly \Closure $resolve;

    /** @var list<string> in the binary form, so every way to write an address is the same */
    private readonly array $own;

    /**
     * @param (\Closure(string): list<string>)|null $resolve host name to addresses; null asks DNS
     * @param list<string>|null $own the addresses of this server; null asks the system
     */
    public function __construct(?\Closure $resolve = null, ?array $own = null)
    {
        $this->resolve = $resolve ?? self::askDns(...);
        $this->own = array_values(array_filter(array_map(
            fn (string $ip): string => (string) @inet_pton($ip),
            $own ?? self::ownAddresses(),
        )));
    }

    /**
     * @throws UrlRefusedException
     */
    public function check(string $url): UrlTarget
    {
        $parts = parse_url($url);
        if ($parts === false || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            throw new UrlRefusedException('This is not a web address.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new UrlRefusedException('The address has to start with http:// or https://.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UrlRefusedException('An address with a user name is not allowed.');
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port !== 80 && $port !== 443) {
            throw new UrlRefusedException('An address with its own port is not allowed.');
        }

        $host = strtolower($parts['host'] ?? '');
        $ips = $this->addressesOf($host);
        foreach ($ips as $ip) {
            // One private address among them is enough to refuse: the next question could be answered with it.
            if (!self::isPublic($ip)) {
                throw new UrlRefusedException('This address is not on the public internet.');
            }
            // A web server trusts a visitor from its own address, and shows its status page, for example.
            if (in_array(inet_pton($ip), $this->own, true)) {
                throw new UrlRefusedException('This is the address of this server itself.');
            }
        }

        // Put together again from the parts that were checked, so curl can't read it in another way.
        $safe = $scheme . '://' . $host . ($port === ($scheme === 'https' ? 443 : 80) ? '' : ':' . $port)
            . ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');

        return new UrlTarget($safe, trim($host, '[]'), $port, $ips[0]);
    }

    public static function isPublic(string $ip): bool
    {
        $bytes = @inet_pton($ip);
        if ($bytes === false) {
            return false;
        }

        $closed = strlen($bytes) === 4 ? self::CLOSED_V4 : self::CLOSED_V6;
        if (strlen($bytes) === 16 && !self::isIn($bytes, self::OPEN_V6)) {
            return false;
        }

        foreach ($closed as $range) {
            if (self::isIn($bytes, $range)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return non-empty-list<string>
     */
    private function addressesOf(string $host): array
    {
        $literal = str_starts_with($host, '[') ? trim($host, '[]') : $host;
        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            return [$literal];
        }

        // 2130706433, 0x7f.1 and 127.1 are ways to write 127.0.0.1 that only some programs understand.
        if (preg_match('/^(?=.{1,253}$)([a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?\.)+(?!\d+$|0x)[a-z0-9-]{2,63}$/', $host) !== 1) {
            throw new UrlRefusedException('The name of the server is not allowed.');
        }

        $ips = ($this->resolve)($host);
        if ($ips === []) {
            throw new UrlRefusedException('The server was not found.');
        }

        return $ips;
    }

    private static function isIn(string $bytes, string $range): bool
    {
        [$network, $length] = explode('/', $range);
        $network = (string) inet_pton($network);
        $whole = intdiv((int) $length, 8);
        $rest = (int) $length % 8;

        if (strncmp($bytes, $network, $whole) !== 0) {
            return false;
        }

        return $rest === 0 || (ord($bytes[$whole]) >> (8 - $rest)) === (ord($network[$whole]) >> (8 - $rest));
    }

    /**
     * @return list<string>
     */
    private static function ownAddresses(): array
    {
        $addresses = [$_SERVER['SERVER_ADDR'] ?? ''];
        foreach (function_exists('net_get_interfaces') ? @net_get_interfaces() ?: [] : [] as $interface) {
            foreach ($interface['unicast'] ?? [] as $unicast) {
                $addresses[] = $unicast['address'] ?? '';
            }
        }

        return array_values(array_filter($addresses, is_string(...)));
    }

    /**
     * @return list<string>
     */
    private static function askDns(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            $ips[] = $record['ipv6'];
        }

        return array_values($ips);
    }
}
