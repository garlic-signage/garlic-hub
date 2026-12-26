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

namespace Tests\Browser\Modules\Playlists;

use Facebook\WebDriver\WebDriverBy;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The online help of the playlists and the media library, also in the modal dialogs.
 */
#[Group('browser')]
class HelpInDialogsTest extends BrowserTestCase
{
	private const string DIALOG_BUTTON = 'dialog[open] .help-button';

	public function testTheComposerAndItsDialogs(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('playlists/playlists.sql');
		$this->loadFixture('playlists/mediapool_files.sql');
		$this->loadFixture('playlists/items.sql');
		$this->connection->executeStatement("INSERT INTO playlists (playlist_id, UID, playlist_mode, playlist_name) VALUES (4, 2, 'multizone', 'Annas Zonen')");
		$this->login('admin');
		$this->visit('/playlists/compose/1');
		$this->waitForVisible('#thePlaylist li.playlist-item');

		$this->click('#itemId-1 .edit-trigger');
		$this->waitForVisible(self::DIALOG_BUTTON);
		$this->click(self::DIALOG_BUTTON);
		$this->waitForVisible('#help-compose-trigger.current');
		$this->click('#editItemDialog button[value="cancel"]');
		$this->waitForVisible('body > #helpPanel #help-compose.current');

		foreach (['conditional-play' => 'conditional-play', 'edit-settings' => 'item-settings'] as $button => $section)
		{
			$this->click('#itemId-1 .' . $button);
			$this->waitForVisible('#editItemDialog #help-compose-' . $section . '.current');
			static::assertCount(1, $this->client()->getWebDriver()->findElements(WebDriverBy::cssSelector(self::DIALOG_BUTTON)));
			$this->click('#editItemDialog button[value="cancel"]');
			$this->waitForGone('#editItemDialog');
		}

		$this->visit('/playlists/compose/4');
		$this->waitForVisible('#help-compose-multizone.current');
		$this->assertNoErrors();
	}

	/**
	 * It leaves the page when it closes, the help must not go with it.
	 */
	public function testTheShareDialog(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('playlists/playlists.sql');
		$this->login('admin');
		$this->visit('/playlists');
		$this->click('.playlist-contextmenu[data-action-id="1"]');
		$this->waitForVisible('.context-menu .share');
		$this->click('.context-menu .share');
		$this->waitForVisible(self::DIALOG_BUTTON);
		$this->click(self::DIALOG_BUTTON);
		$this->waitForVisible('dialog.unit-share #help-share.current');
		$this->click('dialog.unit-share header .close-button');
		$this->waitForVisible('body > #helpPanel');
		$this->assertNoErrors();
	}

	public function testTheUploaderAndItsTabs(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('mediapool/nodes.sql');
		$this->login('anna');
		$this->visit('/mediapool');
		$folder = "//span[contains(@class, 'wb-title') and text()='anna']";
		$this->client()->waitFor($folder, 10);
		$this->client()->getWebDriver()->findElement(WebDriverBy::xpath($folder))->click();
		$this->click('#helpButton');
		$this->waitForVisible('#helpPanel h1');
		static::assertSame(0, $this->client()->executeScript('return document.querySelectorAll("#helpPanel .current").length'));

		$this->click('#openUploadDialog');
		$this->waitForVisible('#uploaderDialog #help-dragDropTab.current');
		$this->click('.tab-button[data-tab="streamTab"]');
		$this->waitForVisible('#help-streamTab.current');
		$this->click('#uploaderDialog #helpPanel .close-button');
		$this->waitForGone('#helpPanel');
		$this->click('#closeUploadDialog');
		$this->waitForGone('#uploaderDialog');
		$this->assertNoErrors();
	}
}
