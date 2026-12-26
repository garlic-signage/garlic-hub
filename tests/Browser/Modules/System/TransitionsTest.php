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

namespace Tests\Browser\Modules\System;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverSelect;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The admin defines two transitions, the composer offers them with their names.
 */
#[Group('browser')]
class TransitionsTest extends BrowserTestCase
{
	private function selector(int $row, string $field): string
	{
		return '#transitionRows .transition-row:nth-of-type(' . ($row + 1) . ') [name$="[' . $field . ']"]';
	}

	public function testADefinedTransitionCanBeChosenInTheComposer(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('playlists/playlists.sql');
		$this->loadFixture('playlists/items.sql');
		$this->loadFixture('playlists/mediapool_files.sql');
		$this->login('admin');
		$this->visit('/system/settings#transitions');
		$driver = $this->client()->getWebDriver();
		foreach ([1 => ['Very slow', 'fade', '3'], 2 => ['Upwards', 'barWipe', '0.8']] as $row => [$name, $type, $duration])
		{
			$this->click('#addTransition');
			$this->waitForVisible($this->selector($row, 'name'));
			$driver->findElement(WebDriverBy::cssSelector($this->selector($row, 'name')))->sendKeys($name);
			new WebDriverSelect($driver->findElement(WebDriverBy::cssSelector($this->selector($row, 'type'))))->selectByValue($type);
			$driver->findElement(WebDriverBy::cssSelector($this->selector($row, 'duration')))->clear()->sendKeys($duration);
		}
		new WebDriverSelect($driver->findElement(WebDriverBy::cssSelector($this->selector(2, 'variant') . '[data-type="barWipe"]')))->selectByValue('bottomToTop');
		$this->click('#transitionRows .transition-row:nth-of-type(2) [name="default"]');
		$this->click('#transitionsForm button[type="submit"]');
		$this->waitForVisible('#transitionRows [name="transitions[2][name]"]');
		static::assertSame('bottomToTop', $driver->findElement(WebDriverBy::cssSelector($this->selector(2, 'variant') . '[data-type="barWipe"]'))->getAttribute('value'));
		static::assertTrue($driver->findElement(WebDriverBy::cssSelector('#transitionRows [name="default"][value="1"]'))->isSelected());

		$this->visit('/playlists/compose/1');
		$this->waitForVisible('#thePlaylist li.playlist-item');
		$this->click('#playlistSettings');
		$this->waitForVisible('#playlistSettingsDialog');
		$select = new WebDriverSelect($driver->findElement(WebDriverBy::id('transition')));
		static::assertSame(['Very slow', 'Upwards'], array_map(static fn($option): string => $option->getText(), array_slice($select->getOptions(), 2)));
		$select->selectByValue('2');
		$this->click('#playlistSettingsForm button[type="submit"]');
		$this->waitForGone('#playlistSettingsDialog');
		static::assertSame(serialize(['transition' => '2']), $this->connection->fetchOne('SELECT properties FROM playlists WHERE playlist_id = 1'));
		$this->assertNoErrors();
	}
}
