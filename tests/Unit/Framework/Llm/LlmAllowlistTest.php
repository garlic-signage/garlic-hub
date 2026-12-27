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

namespace Tests\Unit\Framework\Llm;

use App\Framework\Llm\LlmAllowlist;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class LlmAllowlistTest extends TestCase
{
	/**
	 * @return array<string,array{string,string|null}>
	 */
	public static function entries(): array
	{
		return [
			'ip'                   => ['192.168.1.20', '192.168.1.20'],
			'ip with port'         => ['192.168.1.20:11434', '192.168.1.20:11434'],
			'net'                  => ['192.168.1.0/24', '192.168.1.0/24'],
			'net from a host'      => ['192.168.1.20/24', '192.168.1.0/24'],
			'net with port'        => ['172.18.5.0/20:80', '172.18.0.0/20:80'],
			'full prefix'          => ['10.0.0.1/32', '10.0.0.1'],
			'highest port'         => ['10.0.0.1:65535', '10.0.0.1:65535'],
			'ipv6'                 => ['FD00:0::5', 'fd00::5'],
			'ipv6 net'             => ['fd00::5/64', 'fd00::/64'],
			'ipv6 with port'       => ['[fd00::5]:11434', '[fd00::5]:11434'],
			'ipv6 net with port'   => ['[fd00::5/64]:11434', '[fd00::/64]:11434'],
			'port 0'               => ['10.0.0.1:0', null],
			'port too high'        => ['10.0.0.1:65536', null],
			'prefix too long'      => ['10.0.0.0/33', null],
			'ipv6 prefix too long' => ['fd00::/129', null],
			'empty prefix'         => ['10.0.0.0/', null],
			'two prefixes'         => ['10.0.0.0/8/8', null],
			'name'                 => ['ollama:11434', null],
			'url'                  => ['http://10.0.0.1', null],
			'no ip'                => ['10.0.0.256', null],
			'mapped'               => ['::ffff:10.0.0.1', null],
			'line break'           => ["10.0.0.1\n", null],
			'empty'                => ['', null],
			'metadata'             => ['169.254.169.254', null],
			'link-local net'       => ['169.254.0.0/16', null],
			'ipv6 link-local'      => ['fe80::/10', null],
		];
	}

	#[Group('units')]
	#[DataProvider('entries')]
	public function testAnEntryIsNormalizedOrRefused(string $entry, ?string $expected): void
	{
		static::assertSame($expected, LlmAllowlist::normalize($entry));
	}

	/**
	 * @return array<string,array{string,string,int,bool}>
	 */
	public static function requests(): array
	{
		return [
			'same ip'          => ['10.0.0.1', '10.0.0.1', 80, true],
			'neighbour'        => ['10.0.0.1', '10.0.0.2', 80, false],
			'same port'        => ['10.0.0.1:80', '10.0.0.1', 80, true],
			'other port'       => ['10.0.0.1:80', '10.0.0.1', 81, false],
			'first of the net' => ['192.168.16.0/20', '192.168.16.0', 80, true],
			'last of the net'  => ['192.168.16.0/20', '192.168.31.255', 80, true],
			'before the net'   => ['192.168.16.0/20', '192.168.15.255', 80, false],
			'after the net'    => ['192.168.16.0/20', '192.168.32.0', 80, false],
			'ipv6 net'         => ['fd00::/64', 'fd00::1:2', 80, true],
			'ipv6 other net'   => ['fd00::/64', 'fd00:0:0:1::1', 80, false],
			'mapped ip'        => ['10.0.0.1', '::ffff:10.0.0.1', 80, true],
			'other family'     => ['0.0.0.0/0', '::1', 80, false],
			'no ip'            => ['0.0.0.0/0', 'ollama', 80, false],
		];
	}

	#[Group('units')]
	#[DataProvider('requests')]
	public function testOnlyTheReleasedAddressesAreAllowed(string $entry, string $ip, int $port, bool $allowed): void
	{
		// a wrong entry and one which does not fit do not hide the next one
		static::assertSame($allowed, new LlmAllowlist(['wrong', '10.99.0.1', $entry])->allows($ip, $port));
	}

	#[Group('units')]
	public function testWithoutAReleaseNothingIsAllowed(): void
	{
		static::assertFalse(new LlmAllowlist()->allows('127.0.0.1', 11434));
	}
}
