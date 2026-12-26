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

use Facebook\WebDriver\Interactions\WebDriverActions;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The times are drawn with the real mouse, saved and shown again.
 */
#[Group('browser')]
class ScreenTimesTest extends BrowserTestCase
{
	private const string AGENT = 'GAPI/1.0 (UUID:3f0cd56c-d511-486a-a8e1-9d2cefd78b3f; NAME:Eingang) garlic-macOS/v0.6.0.679 (MODEL:Garlic)';

	/**
	 * @return list<string>
	 */
	private function times(int $day): array
	{
		/** @var list<string> $times */
		$times = $this->client()->executeScript('return [...document.querySelectorAll(".week-day[data-day=\"' . $day . '\"] .week-time")].map((time) => time.textContent)');

		return $times;
	}

	public function testTheTimesAreDrawnCopiedAndSaved(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->browser()->request('GET', '/smil-index?owner_id=2', ['headers' => ['User-Agent' => self::AGENT]]);
		$this->login('admin');
		$this->visit('/player/screen-times/' . $this->connection->fetchOne('SELECT player_id FROM player'));
		$this->waitForGone('.week');
		$this->click('[name="active"]');
		$this->waitForVisible('.week-table');

		$driver = $this->client()->getWebDriver();
		static::assertInstanceOf(RemoteWebDriver::class, $driver);
		// the whole day has to be visible, the mouse counts from the middle of the visible part
		$driver->manage()->window()->setSize(new WebDriverDimension(1400, 1600));
		$monday = $driver->findElement(WebDriverBy::cssSelector('.week-day[data-day="0"]'));
		// an hour is 32 pixels high, the position counts from the middle at 12:00
		new WebDriverActions($driver)->moveToElement($monday, 0, -126)->clickAndHold()->moveByOffset(0, 60)->moveByOffset(0, 60)->release()->perform();
		static::assertSame(['08:00 – 12:00'], $this->times(0));

		$this->click('.week-day[data-day="0"] .copy-period');
		static::assertSame(['08:00 – 12:00'], $this->times(6));
		$this->click('#screenTimes button[type="submit"]');

		$this->client()->waitFor('[name="active"][checked]', 10);
		static::assertSame(['08:00 – 12:00'], $this->times(3));
		$this->assertNoErrors();
	}
}
