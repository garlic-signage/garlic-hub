<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2026 Nikolaos Sagiadinos <garlic@saghiadinos.de>
 This file is part of the garlic-hub source code

 This program is free software: you can redistribute it and/or modify
 it under the terms of the GNU Affero General Public License, version 3,
 as published by the Free Software Foundation.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU Affero General Public License for more details.

 You should have received a copy of the GNU Affero General Public License
 along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/
declare(strict_types=1);


namespace App\Modules\Mediapool\Utils;

use App\Framework\Exceptions\TranslatableModuleException;

/**
 * Decides whether the server may fetch an address which a user has typed in, and names the one IP
 * address the request has to use. Addresses of the own network are not allowed.
 */
class SsrfValidator
{
	/** gives all IPv4 and IPv6 addresses of a host name, an empty list when there are none */
	private readonly \Closure $resolver;

	/**
	 * @param (callable(string): list<string>)|null $resolver gives the IPs of a host name
	 */
	public function __construct(?callable $resolver = null)
	{
		$this->resolver = $resolver !== null ? $resolver(...) : self::resolveByDns(...);
	}

	/**
	 * @return array{ip: string, host: string, port: int, path: string}
	 * @throws TranslatableModuleException
	 */
	public function validateAndResolveUrl(string $url): array
	{
		$parsed = parse_url($url);

		if (!isset($parsed['scheme'], $parsed['host']))
			throw new TranslatableModuleException('mediapool', 'url_invalid', ['url' => $url]);

		if (!in_array(strtolower($parsed['scheme']), ['https', 'http'], true))
			throw new TranslatableModuleException('mediapool', 'url_invalid', ['url' => $url]);

		// an IPv6 address as host stands in brackets
		$host = trim($parsed['host'], '[]');
		$port = $parsed['port'] ?? (strtolower($parsed['scheme']) === 'https' ? 443 : 80);

		// an IP address as host needs no name server and is checked like every other
		$ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver)($host);
		if ($ips === [])
			throw new TranslatableModuleException('mediapool', 'url_not_resolvable', ['url' => $url]);

		// one address of the own network is enough to refuse: curl could take any of them
		foreach ($ips as $ip)
		{
			if (!$this->isPublicIp($ip))
				throw new TranslatableModuleException('mediapool', 'url_not_allowed', ['url' => $url]);
		}

		return ['ip' => $ips[0], 'host' => $host, 'port' => $port, 'path' => $parsed['path'] ?? '/'];
	}

	/**
	 * The A and AAAA records, an empty list without a record.
	 *
	 * @return list<string>
	 */
	private static function resolveByDns(string $host): array
	{
		$ips = [];
		foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record)
		{
			$ip = $record['ip'] ?? $record['ipv6'] ?? null;
			if (is_string($ip))
				$ips[] = $ip;
		}

		return $ips;
	}

	private function isPublicIp(string $ip): bool
	{
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false)
			return $this->isPublicIpv4($ip);

		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false)
			return $this->isPublicIpv6($ip);

		return false;
	}

	private function isPublicIpv4(string $ip): bool
	{
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false)
			return false;

		// the filter has accepted an IPv4 address, so ip2long() gives a number
		// @infection-ignore-all the cast is only for the type, the filter has accepted an IPv4 address
		$long = (int) ip2long($ip);

		// link local (cloud metadata services): the filter rejects it since PHP 8.2 already, this check stays for safety
		// @infection-ignore-all the filter above rejects 169.254.0.0/16 before, so the check can not be reached
		$linkLocal = ($long & 0xFFFF0000) === 0xA9FE0000;

		// not covered by the filter: the shared address space of carriers (100.64.0.0/10, where some providers put
		// their metadata services) and multicast
		return !$linkLocal
			&& ($long & 0xFFC00000) !== 0x64400000
			&& ($long & 0xF0000000) !== 0xE0000000;
	}

	/**
	 * Only global unicast (2000::/3). That leaves out loopback, link local, unique local, multicast, IPv4-mapped and
	 * NAT64 (64:ff9b::/96). Inside 2000::/3 the ranges which lead to an IPv4 address or are no real hosts are refused:
	 * Teredo (2001::/32), documentation (2001:db8::/32) and 6to4 (2002::/16).
	 */
	private function isPublicIpv6(string $ip): bool
	{
		// the filter has accepted an IPv6 address, so inet_pton() gives 16 bytes
		$binary = (string) inet_pton($ip);

		if ((ord($binary[0]) & 0xE0) !== 0x20)
			return false;

		return !str_starts_with($binary, "\x20\x01\x00\x00")
			&& !str_starts_with($binary, "\x20\x01\x0d\xb8")
			&& !str_starts_with($binary, "\x20\x02");
	}
}
