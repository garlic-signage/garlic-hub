<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

namespace Tests\Unit\Modules\Mediapool\Utils;

use App\Framework\Exceptions\TranslatableModuleException;
use App\Modules\Mediapool\Utils\SsrfValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The names are resolved by a table of the test, so no test needs a network.
 */
class SsrfValidatorTest extends TestCase
{
	/** @var array<string,list<string>> host => IPs */
	private const array DNS = [
		'media.example.com' => ['93.184.216.34'],
		'v6.example.com'    => ['2606:2800:220:1::1'],
		'both.example.com'  => ['93.184.216.34', '2606:2800:220:1::1'],
		'intranet.example'  => ['10.0.0.5'],
		'router.example'    => ['192.168.1.1'],
		'docker.example'    => ['172.17.0.2'],
		'loopback.example'  => ['127.0.0.1'],
		'metadata.example'  => ['169.254.169.254'],
		'carrier.example'   => ['100.100.100.200'],
		'zero.example'      => ['0.0.0.0'],
		'multicast.example' => ['224.0.0.1'],
		'broadcast.example' => ['255.255.255.255'],
		'dual.example'      => ['93.184.216.34', '::1'],
		'ula.example'       => ['fd00::5'],
	];

	private function validator(): SsrfValidator
	{
		return new SsrfValidator(static fn(string $host): array => self::DNS[$host] ?? []);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function invalidUrlProvider(): array
	{
		return [
			'no host'                  => ['not a url'],
			'empty'                    => [''],
			'only a scheme'            => ['http://'],
			'ftp'                      => ['ftp://media.example.com/file.jpg'],
			'file'                     => ['file:///etc/passwd'],
			'gopher'                   => ['gopher://media.example.com/'],
			'javascript'               => ['javascript:alert(1)'],
			'data url'                 => ['data:text/plain;base64,AAAA'],
			'no scheme'                => ['//media.example.com/a.jpg'],
			'upper case file'          => ['FILE:///etc/passwd'],
		];
	}

	#[Group('units')]
	#[DataProvider('invalidUrlProvider')]
	public function testAnUrlWhichIsNoHttpAddressIsInvalid(string $url): void
	{
		$this->expectException(TranslatableModuleException::class);
		$this->expectExceptionMessage('url_invalid');

		$this->validator()->validateAndResolveUrl($url);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function notAllowedProvider(): array
	{
		return [
			'private 10'                => ['http://intranet.example/a.jpg'],
			'private 192.168'           => ['https://router.example/a.jpg'],
			'private 172.16/12'         => ['http://docker.example/a.jpg'],
			'loopback'                  => ['http://loopback.example/a.jpg'],
			'cloud metadata'            => ['http://metadata.example/latest/meta-data/'],
			'shared address space'      => ['http://carrier.example/'],
			'this network'              => ['http://zero.example/'],
			'multicast'                 => ['http://multicast.example/'],
			'broadcast'                 => ['http://broadcast.example/'],
			'loopback as address'       => ['http://127.0.0.1/a.jpg'],
			'loopback with port'        => ['http://127.0.0.1:8080/admin'],
			'private as address'        => ['http://10.1.2.3/a.jpg'],
			'metadata as address'       => ['http://169.254.169.254/latest/meta-data/'],
			'shared space as address'   => ['http://100.64.0.1/'],
			'user info trick'           => ['http://media.example.com@loopback.example/a.jpg'],
			'public A, internal AAAA'   => ['http://dual.example/a.jpg'],
			'unique local by name'      => ['http://ula.example/a.jpg'],
			'ipv6 loopback'             => ['http://[::1]/a.jpg'],
			'ipv6 unspecified'          => ['http://[::]/a.jpg'],
			'ipv6 link local'           => ['http://[fe80::1]/a.jpg'],
			'ipv6 unique local'         => ['http://[fd12:3456::1]/a.jpg'],
			'ipv6 multicast'            => ['http://[ff02::1]/a.jpg'],
			'ipv6 site local'           => ['http://[fec0::1]/a.jpg'],
			'ipv4 mapped'               => ['http://[::ffff:127.0.0.1]/a.jpg'],
			'nat64'                     => ['http://[64:ff9b::7f00:1]/a.jpg'],
			'teredo'                    => ['http://[2001::1]/a.jpg'],
			'documentation'             => ['http://[2001:db8::1]/a.jpg'],
			'6to4'                      => ['http://[2002:7f00:1::1]/a.jpg'],
		];
	}

	#[Group('units')]
	#[DataProvider('notAllowedProvider')]
	public function testAnAddressOfTheOwnNetworkIsNotAllowed(string $url): void
	{
		$this->expectException(TranslatableModuleException::class);
		$this->expectExceptionMessage('url_not_allowed');

		$this->validator()->validateAndResolveUrl($url);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function notResolvableProvider(): array
	{
		return [
			'unknown host'         => ['http://nowhere.example/a.jpg'],
			'loopback as a number' => ['http://2130706433/a.jpg'],
			'loopback short'       => ['http://127.1/a.jpg'],
		];
	}

	#[Group('units')]
	#[DataProvider('notResolvableProvider')]
	public function testAHostWithoutAnAddressIsNotResolvable(string $url): void
	{
		$this->expectException(TranslatableModuleException::class);
		$this->expectExceptionMessage('url_not_resolvable');

		$this->validator()->validateAndResolveUrl($url);
	}

	/**
	 * @throws TranslatableModuleException
	 */
	#[Group('units')]
	public function testAPublicAddressGivesTheIpToPin(): void
	{
		static::assertSame(
			['ip' => '93.184.216.34', 'host' => 'media.example.com', 'port' => 443, 'path' => '/img/a.jpg'],
			$this->validator()->validateAndResolveUrl('https://media.example.com/img/a.jpg?size=big')
		);
	}

	/**
	 * @return array<string, array{string,int,string}>
	 */
	public static function portAndPathProvider(): array
	{
		return [
			'http default'    => ['http://media.example.com/a.jpg', 80, '/a.jpg'],
			'https default'   => ['https://media.example.com/a.jpg', 443, '/a.jpg'],
			'own port'        => ['http://media.example.com:8080/a.jpg', 8080, '/a.jpg'],
			'no path'         => ['https://media.example.com', 443, '/'],
			'upper case host' => ['HTTPS://media.example.com/a.jpg', 443, '/a.jpg'],
		];
	}

	/**
	 * @throws TranslatableModuleException
	 */
	#[Group('units')]
	#[DataProvider('portAndPathProvider')]
	public function testPortAndPathAreTakenFromTheUrl(string $url, int $port, string $path): void
	{
		$result = $this->validator()->validateAndResolveUrl($url);

		static::assertSame($port, $result['port']);
		static::assertSame($path, $result['path']);
		static::assertSame('93.184.216.34', $result['ip']);
	}

	/**
	 * A public address as host needs no name server.
	 *
	 * @throws TranslatableModuleException
	 */
	#[Group('units')]
	public function testAPublicIpAddressIsAllowed(): void
	{
		static::assertSame('93.184.216.34', $this->validator()->validateAndResolveUrl('http://93.184.216.34/a.jpg')['ip']);
	}

	/**
	 * The brackets belong to the URL, not to the address.
	 *
	 * @throws TranslatableModuleException
	 */
	#[Group('units')]
	public function testAPublicIpv6AddressIsAllowed(): void
	{
		$result = $this->validator()->validateAndResolveUrl('https://[2606:4700::1111]/a.jpg');

		static::assertSame('2606:4700::1111', $result['ip']);
		static::assertSame('2606:4700::1111', $result['host']);
	}

	/**
	 * @return array<string, array{string,string}>
	 */
	public static function publicHostProvider(): array
	{
		return [
			'only AAAA'      => ['https://v6.example.com/a.jpg', '2606:2800:220:1::1'],
			'A and AAAA'     => ['https://both.example.com/a.jpg', '93.184.216.34'],
		];
	}

	/**
	 * @throws TranslatableModuleException
	 */
	#[Group('units')]
	#[DataProvider('publicHostProvider')]
	public function testAHostWithPublicAddressesGivesTheFirstToPin(string $url, string $ip): void
	{
		static::assertSame($ip, $this->validator()->validateAndResolveUrl($url)['ip']);
	}

	/**
	 * The edges of the blocked ranges: link local 169.254/16, shared space 100.64/10, multicast 224/4.
	 *
	 * @return array<string, array{string}>
	 */
	public static function edgeProvider(): array
	{
		return [
			'before link local'    => ['169.253.255.255'],
			'after link local'     => ['169.255.0.0'],
			'before shared space'  => ['100.63.255.255'],
			'after shared space'   => ['100.128.0.0'],
			'before multicast'     => ['223.255.255.255'],
		];
	}

	/**
	 * @throws TranslatableModuleException
	 */
	#[Group('units')]
	#[DataProvider('edgeProvider')]
	public function testAnAddressNextToABlockedRangeIsAllowed(string $ip): void
	{
		static::assertSame($ip, $this->validator()->validateAndResolveUrl('http://' . $ip . '/a.jpg')['ip']);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function blockedEdgeProvider(): array
	{
		return [
			'first link local'    => ['169.254.0.0'],
			'last link local'     => ['169.254.255.255'],
			'first shared space'  => ['100.64.0.0'],
			'last shared space'   => ['100.127.255.255'],
			'first multicast'     => ['224.0.0.0'],
			'last multicast'      => ['239.255.255.255'],
		];
	}

	#[Group('units')]
	#[DataProvider('blockedEdgeProvider')]
	public function testTheEdgesOfABlockedRangeAreNotAllowed(string $ip): void
	{
		$this->expectException(TranslatableModuleException::class);
		$this->expectExceptionMessage('url_not_allowed');

		$this->validator()->validateAndResolveUrl('http://' . $ip . '/a.jpg');
	}

	/**
	 * Without an own resolver the name server is asked: localhost is always the own machine.
	 */
	#[Group('units')]
	public function testTheSystemResolverKnowsLocalhost(): void
	{
		$this->expectException(TranslatableModuleException::class);
		$this->expectExceptionMessage('url_not_allowed');

		new SsrfValidator()->validateAndResolveUrl('http://localhost/a.jpg');
	}
}
