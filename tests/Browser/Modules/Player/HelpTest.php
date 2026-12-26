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

use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The online help opens beside the page, at the section of the open tab.
 */
#[Group('browser')]
class HelpTest extends BrowserTestCase
{
	public function testTheHelpFollowsThePageAndItsTab(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('acl/players.sql');
		$this->connection->executeStatement('UPDATE player SET model = 5, status = 3, licence_id = 1');
		$this->login('admin');

		$this->visit('/player');
		$this->click('#helpButton');
		$this->waitForVisible('#helpPanel h1');
		static::assertTrue($this->client()->executeAsyncScript('const done = arguments[0]; const image = document.querySelector("#helpPanel img"); image.decode().then(() => done(true), () => done(false));'));

		$this->visit('/player/device-management/1#configuration');
		$this->waitForVisible('#help-device-management-configuration.current');
		$this->click('.tab-button[data-tab="commands"]');
		$this->waitForVisible('#help-device-management-commands.current');

		$this->visit('/');
		static::assertSame(0, $this->client()->executeScript('return document.querySelectorAll("#helpButton, #helpPanel").length'));
		$this->assertNoErrors();
	}
}
