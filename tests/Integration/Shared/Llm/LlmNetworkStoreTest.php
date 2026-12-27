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

namespace Tests\Integration\Shared\Llm;

use App\Framework\Exceptions\CoreException;
use App\Shared\Llm\LlmNetworkStore;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('io')]
class LlmNetworkStoreTest extends TestCase
{
	private string $directory;

	protected function setUp(): void
	{
		parent::setUp();
		$this->directory = sys_get_temp_dir() . '/garlic-hub-networks-' . bin2hex(random_bytes(4));
	}

	protected function tearDown(): void
	{
		@unlink($this->directory . '/llm_networks.json');
		@rmdir($this->directory);
		@unlink($this->directory);
		parent::tearDown();
	}

	public function testEveryCompanyKeepsItsOwnAddresses(): void
	{
		$store = new LlmNetworkStore($this->directory);
		static::assertSame([], $store->load(1));

		$store->save(2, ['10.0.0.2']);
		$store->save(1, ['192.168.1.0/24', '10.0.0.1:80']);
		$store->save(2, ['10.0.0.3']);

		static::assertSame([['192.168.1.0/24', '10.0.0.1:80'], ['10.0.0.3'], []], [$store->load(1), $store->load(2), $store->load(3)]);
		static::assertSame(['llm_networks.json'], array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])));
	}

	public function testABrokenFileReleasesNothing(): void
	{
		mkdir($this->directory);
		$store = new LlmNetworkStore($this->directory);
		foreach (['{"1": ["10.0.0.1"', '"10.0.0.1"', '{"1": "10.0.0.1"}', '{"1": [5, null]}'] as $content)
		{
			file_put_contents($this->directory . '/llm_networks.json', $content);
			static::assertSame([], $store->load(1), $content);
		}
	}

	public function testADirectoryWhichIsNotWritableIsAnError(): void
	{
		touch($this->directory);

		$this->expectException(CoreException::class);
		new LlmNetworkStore($this->directory)->save(1, ['10.0.0.1']);
	}
}
