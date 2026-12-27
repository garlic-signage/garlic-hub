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

namespace App\Framework\Llm;

/**
 * The internal addresses which an admin has released for LLMs: an IP address or a network, with or without a port.
 * 192.168.1.20, 192.168.1.0/24, 192.168.1.20:11434, fd00::/64, [fd00::5]:11434
 */
final readonly class LlmAllowlist
{
	/**
	 * @param list<string> $entries
	 */
	public function __construct(private array $entries = [])
	{}

	/**
	 * The entry in its short form, a network with its first address. Null when it is no address or network, or one
	 * which is never allowed (LlmAddress).
	 */
	public static function normalize(string $entry): ?string
	{
		$parsed = self::parse($entry);
		if ($parsed === null)
			return null;

		$ip = (string) inet_ntop($parsed['network']);
		if (LlmAddress::isBlockedAddress($ip))
			return null;

		$bits    = strlen($parsed['network']) * 8;
		$address = $parsed['prefix'] === $bits ? $ip : $ip . '/' . $parsed['prefix'];
		if ($parsed['port'] === null)
			return $address;

		return ($bits === 128 ? '[' . $address . ']' : $address) . ':' . $parsed['port'];
	}

	public function allows(string $ip, int $port): bool
	{
		$binary = LlmAddress::toBinary($ip);
		if ($binary === null)
			return false;

		foreach ($this->entries as $entry)
		{
			$parsed = self::parse($entry);
			if ($parsed === null || strlen($parsed['network']) !== strlen($binary))
				continue;

			if (($parsed['port'] === null || $parsed['port'] === $port) && self::mask($binary, $parsed['prefix']) === $parsed['network'])
				return true;
		}

		return false;
	}

	/**
	 * @return array{network:string, prefix:int, port:int|null}|null the network as bytes
	 */
	private static function parse(string $entry): ?array
	{
		// an IPv6 address stands in brackets when a port follows
		if (preg_match('/^(?|\[([0-9a-f:.\/]+)\]:(\d{1,5})|([0-9.\/]+):(\d{1,5})|([0-9a-f:.\/]+))$/Di', $entry, $matches) !== 1)
			return null;

		$port = isset($matches[2]) ? (int) $matches[2] : null;
		if ($port !== null && ($port < 1 || $port > 65535))
			return null;

		$parts = explode('/', $matches[1]);
		// an IPv4 address mapped into IPv6 has to be entered as IPv4 address
		if (count($parts) > 2 || filter_var($parts[0], FILTER_VALIDATE_IP) === false || strlen((string) inet_pton($parts[0])) !== strlen((string) LlmAddress::toBinary($parts[0])))
			return null;

		$binary = (string) inet_pton($parts[0]);
		$bits   = strlen($binary) * 8;
		$prefix = $parts[1] ?? (string) $bits;
		if (preg_match('/^\d{1,3}$/D', $prefix) !== 1 || (int) $prefix > $bits)
			return null;

		return ['network' => self::mask($binary, (int) $prefix), 'prefix' => (int) $prefix, 'port' => $port];
	}

	/**
	 * The first $prefix bits of the address, the others are 0.
	 */
	private static function mask(string $binary, int $prefix): string
	{
		$mask = str_repeat("\xff", intdiv($prefix, 8));
		if ($prefix % 8 !== 0)
			$mask .= chr((0xff << (8 - $prefix % 8)) & 0xff);

		return $binary & str_pad($mask, strlen($binary), "\0");
	}
}
