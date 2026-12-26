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

namespace Tests\Browser\Modules\Player;

use Facebook\WebDriver\WebDriverBy;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The playlist of a player is chosen in the dialog of its context menu and taken away again.
 */
#[Group('browser')]
class PlaylistDialogTest extends BrowserTestCase
{
	private function playlistOfThePlayer(): int
	{
		return (int) $this->connection->fetchOne('SELECT playlist_id FROM player WHERE player_id = 1');
	}

	private function openDialog(): void
	{
		$this->click('.player-contextmenu[data-action-id="1"]');
		$this->waitForVisible('.context-menu .playlist');
		$this->click('.context-menu .playlist');
		$this->waitForVisible('.player-playlist');
	}

	public function testAPlaylistIsChosenAndTakenAway(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('acl/players.sql');
		$this->loadFixture('playlists/playlists.sql');
		$this->connection->executeStatement('UPDATE player SET playlist_id = 0, status = 2, licence_id = 1, model = 6 WHERE player_id = 1');
		$name = (string) $this->connection->fetchOne('SELECT playlist_name FROM playlists WHERE playlist_id = 1');
		$this->login('admin');
		$this->visit('/player');

		$this->openDialog();
		$this->waitForGone('.unassign-playlist');
		$driver = $this->client()->getWebDriver();
		$this->client()->waitFor('#player_playlist_suggestions option[data-value="1"]', 10);
		// the browser shows the suggestions in a window of its own, so the name is typed
		$driver->switchTo()->activeElement()->sendKeys('No such');
		$this->click('.player-playlist button[type="submit"]');
		$this->waitForVisible('.playlist-error');
		static::assertSame(0, $this->playlistOfThePlayer());
		$driver->findElement(WebDriverBy::id('player_playlist_search'))->clear()->sendKeys($name);
		$this->click('.player-playlist button[type="submit"]');
		$driver->wait(10)->until(fn() => $this->playlistOfThePlayer() === 1);
		$this->client()->waitForInvisibility('.player-playlist', 10);
		static::assertSame($name, $this->text('ul.results-body[data-id="1"] li.playlist_id a[href="/playlists/compose/1"]'));

		$this->visit('/player');
		static::assertSame($name, $this->text('ul.results-body[data-id="1"] li.playlist_id a[href="/playlists/compose/1"]'));
		$this->openDialog();
		$this->waitForVisible('.unassign-playlist');
		$this->click('.unassign-playlist');
		$driver->wait(10)->until(fn() => $this->playlistOfThePlayer() === 0);
		static::assertSame('', $this->text('ul.results-body[data-id="1"] li.playlist_id'));
		$this->assertNoErrors();
	}
}
