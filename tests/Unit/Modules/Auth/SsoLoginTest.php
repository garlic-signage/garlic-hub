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

namespace Tests\Unit\Modules\Auth;

use App\Modules\Auth\SsoLogin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

class SsoLoginTest extends TestCase
{
	/** @var array<string, mixed> */
	private array $server;

	protected function setUp(): void
	{
		$this->server = $_SERVER;
		unset($_SERVER['HTTPS'], $_SERVER['SERVER_PORT'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
	}

	protected function tearDown(): void
	{
		$_SERVER = $this->server;
	}

	/**
	 * @param array<string, string> $server
	 */
	#[Group('units')]
	#[DataProvider('provideServers')]
	public function testTheRedirectUriIsTheAddressTheBrowserCalled(array $server, string $expected): void
	{
		$_SERVER = array_merge($_SERVER, $server, ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/users/sso']);

		static::assertSame($expected . '/login/sso/callback', SsoLogin::redirectUri(ServerRequestFactory::createFromGlobals()));
	}

	/**
	 * @return array<string, array{array<string, string>, string}>
	 */
	public static function provideServers(): array
	{
		return [
			'proxy ends TLS'                   => [['HTTP_HOST' => 'hub.example.test', 'SERVER_PORT' => '80', 'HTTP_X_FORWARDED_PROTO' => 'https'], 'https://hub.example.test'],
			'proxy ends TLS on its own port'   => [['HTTP_HOST' => 'hub.example.test:8443', 'SERVER_PORT' => '80', 'HTTP_X_FORWARDED_PROTO' => 'https'], 'https://hub.example.test:8443'],
			'http on a mapped port'            => [['HTTP_HOST' => 'hub.example.test:8080', 'SERVER_PORT' => '80'], 'http://hub.example.test:8080'],
			'https without a proxy'            => [['HTTP_HOST' => 'hub.example.test', 'SERVER_PORT' => '443', 'HTTPS' => 'on'], 'https://hub.example.test'],
		];
	}
}
