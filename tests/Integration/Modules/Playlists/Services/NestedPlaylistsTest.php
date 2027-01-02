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

namespace Tests\Integration\Modules\Playlists\Services;

use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Repositories\PlaylistsRepository;
use App\Modules\Playlists\Services\NestedPlaylists;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Integration\Support\RepositoryTestCase;

/**
 * The report of a playlist counts the plays of all playlists which play with it.
 */
#[Group('db')]
class NestedPlaylistsTest extends RepositoryTestCase
{
	private NestedPlaylists $nestedPlaylists;

	protected function setUp(): void
	{
		parent::setUp();
		foreach (range(10, 16) as $id)
			$this->connection->insert('playlists', ['playlist_id' => $id, 'UID' => 2, 'playlist_name' => 'Playlist ' . $id]);

		$this->nestedPlaylists = new NestedPlaylists(new ItemsRepository($this->connection), new PlaylistsRepository($this->connection));
	}

	private function addItem(int $playlistId, int $resource, string $type = 'playlist'): void
	{
		$this->connection->insert('playlists_items', ['playlist_id' => $playlistId, 'UID' => 2, 'item_type' => $type, 'file_resource' => (string) $resource, 'item_name' => 'Item']);
	}

	private function saveLayout(int $playlistId, mixed $zones): void
	{
		$this->connection->update('playlists', ['playlist_mode' => 'multizone', 'layout' => serialize(['zones' => $zones])], ['playlist_id' => $playlistId]);
	}

	public function testAPlaylistWithoutOthersIsAlone(): void
	{
		static::assertSame([10], $this->nestedPlaylists->findIds(10));
	}

	/**
	 * A template has its own id in the same column: it is no playlist.
	 */
	public function testThePlaylistsInTheItemsAreFoundOnEveryLevel(): void
	{
		$this->addItem(10, 11);
		$this->addItem(10, 12);
		$this->addItem(10, 16, 'template');
		$this->addItem(12, 13);
		$this->addItem(13, 14);
		$this->addItem(15, 10);

		static::assertSame([10, 11, 12, 13, 14], $this->nestedPlaylists->findIds(10));
	}

	/**
	 * The layouts of former versions have the ids as text.
	 */
	public function testThePlaylistsOfTheZonesAreFoundWithTheirItems(): void
	{
		$this->saveLayout(11, [1 => ['zone_playlist_id' => 12], 2 => ['zone_playlist_id' => '13']]);
		$this->addItem(13, 14);

		static::assertSame([11, 12, 13, 14], $this->nestedPlaylists->findIds(11));
	}

	public function testAPlaylistInSeveralPlacesIsFoundOnce(): void
	{
		$this->addItem(10, 11);
		$this->addItem(10, 11);
		$this->addItem(10, 12);
		$this->addItem(12, 11);

		static::assertSame([10, 11, 12], $this->nestedPlaylists->findIds(10));
	}

	/**
	 * The insert of an item prevents it, but the search must not run for ever.
	 */
	public function testPlaylistsWhichContainEachOtherEndTheSearch(): void
	{
		$this->addItem(10, 11);
		$this->addItem(11, 10);

		static::assertSame([10, 11], $this->nestedPlaylists->findIds(10));
	}

	/**
	 * @return array<string,array{mixed}>
	 */
	public static function provideZonesWithoutPlaylist(): array
	{
		return [
			'no zones'     => [null],
			'no list'      => ['12'],
			'broken zones' => [['12', [], ['zone_playlist_id' => 'x'], ['zone_playlist_id' => null]]],
			'not chosen'   => [[['zone_playlist_id' => 0]]],
		];
	}

	#[DataProvider('provideZonesWithoutPlaylist')]
	public function testAZoneWithoutAPlaylistIsLeftOut(mixed $zones): void
	{
		$this->saveLayout(11, $zones);

		static::assertSame([11], $this->nestedPlaylists->findIds(11));
	}
}
