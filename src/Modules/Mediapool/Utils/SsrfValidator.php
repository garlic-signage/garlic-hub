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
use App\Framework\Security\PublicIp;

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
			if (!PublicIp::isPublic($ip))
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
}
