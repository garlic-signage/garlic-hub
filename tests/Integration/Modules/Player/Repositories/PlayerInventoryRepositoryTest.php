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

namespace Tests\Integration\Modules\Player\Repositories;

use App\Modules\Player\Repositories\PlayerInventoryRepository;
use Doctrine\DBAL\Exception;
use PHPUnit\Framework\Attributes\Group;
use Tests\Integration\Support\RepositoryTestCase;

#[Group('db')]
class PlayerInventoryRepositoryTest extends RepositoryTestCase
{
	private PlayerInventoryRepository $repository;

	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('player/playlists.sql');
		$this->loadFixture('player/players.sql');
		$this->repository = new PlayerInventoryRepository($this->connection);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function file(string $uri, string $state = 'complete', ?string $modified = null): array
	{
		return ['resource_uri' => $uri, 'state' => $state, 'file_size' => 100, 'transferred_size' => 0, 'last_modified' => $modified];
	}

	/**
	 * @throws Exception
	 */
	public function testANewInventoryReplacesOnlyTheOneOfThePlayer(): void
	{
		$checksum = str_repeat('b', 64);
		$this->repository->replace(1, [$this->file('http://hub/old.jpg'), $this->file('http://hub/delivery.php/' . $checksum . '.jpg', 'transfer')]);
		$this->repository->replace(2, [$this->file('http://hub/old.jpg')]);

		// a file twice in the report counts once
		$this->repository->replace(1, [$this->file('http://hub/delivery.php/' . $checksum . '.jpg'), $this->file('http://hub/delivery.php/' . $checksum . '.jpg')]);

		$files = $this->repository->findByPlayer(1);
		static::assertCount(1, $files);
		static::assertSame([$checksum, 'complete'], [$files[0]['checksum'], $files[0]['state']]);
		static::assertSame([''], array_column($this->repository->findByPlayer(2), 'checksum'));
	}

	/**
	 * @throws Exception
	 */
	public function testAnUnchangedInventoryIsNotWritten(): void
	{
		$this->repository->replace(1, [$this->file('http://hub/a.jpg'), $this->file('http://hub/b.jpg')]);

		$this->repository->replace(1, [$this->file('http://hub/b.jpg', modified: '2026-12-24 10:00:00'), $this->file('http://hub/a.jpg')]);

		static::assertSame([null, null], array_column($this->repository->findByPlayer(1), 'last_modified'));
	}

	/**
	 * @throws Exception
	 */
	public function testTheInventoryOfADeletedPlayerIsRemoved(): void
	{
		$this->repository->replace(1, [$this->file('http://hub/a.jpg')]);

		$this->repository->replace(2, [$this->file('http://hub/a.jpg')]);
		$this->connection->delete('player', ['player_id' => 1]);

		$this->repository->deleteWithoutPlayer();

		static::assertSame([], $this->repository->findByPlayer(1));
		static::assertCount(1, $this->repository->findByPlayer(2));
	}
}
