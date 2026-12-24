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

namespace Tests\Unit\Modules\Player\Helper\Index;

use App\Modules\Player\Helper\Index\IndexUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('units')]
class IndexUrlTest extends TestCase
{
	/**
	 * @return array<string,array{mixed,string}>
	 */
	public static function hosts(): array
	{
		return [
			'a name'           => ['hub.example.com', 'http://hub.example.com/smil-index'],
			'with a port'      => ['192.168.1.5:8080', 'http://192.168.1.5:8080/smil-index'],
			'ipv6'             => ['[fd00::1]:8080', 'http://[fd00::1]:8080/smil-index'],
			'a path in it'     => ['evil.example/x?', ''],
			'a user in it'     => ['hub@evil.example', ''],
			'a line break'     => ["hub.example.com\n", ''],
			'missing'          => [null, ''],
		];
	}

	#[DataProvider('hosts')]
	public function testTheAddressComesFromTheHostOfTheRequest(mixed $host, string $expected): void
	{
		static::assertSame($expected, IndexUrl::fromServer(['HTTP_HOST' => $host]));
	}
}
