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

namespace App\Framework\Security;

/**
 * Whether an IP address is one of the internet, not of the own network, of the machine itself or reserved.
 */
final class PublicIp
{
	public static function isPublic(string $ip): bool
	{
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false)
			return self::isPublicIpv4($ip);

		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false)
			return self::isPublicIpv6($ip);

		return false;
	}

	private static function isPublicIpv4(string $ip): bool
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
	private static function isPublicIpv6(string $ip): bool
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
