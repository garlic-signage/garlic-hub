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

use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The admin filters the overview by the owner, chosen or with a part of his name, and takes the filter back. Users: 1 admin, 2 anna, 3 bernd.
 */
#[Group('browser')]
class OwnerFilterTest extends BrowserTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('playlists/playlists.sql');
	}

	/**
	 * @return list<string>
	 */
	private function owners(): array
	{
		return $this->client()->executeScript('return [...new Set([...document.querySelectorAll(".results-body .UID")].map(cell => cell.textContent.trim()))].sort()');
	}

	/**
	 * Types like a user: input, the suggestions come, change with the chosen name.
	 */
	private function type(string $name): void
	{
		$this->client()->executeScript('const f = document.getElementById("UID_search"); f.value = arguments[0]; f.dispatchEvent(new Event("input"));', [$name]);
		if ($name !== '')
			$this->client()->getWebDriver()->wait(5)->until(fn() => $this->client()->executeScript('return document.querySelector("#UID_suggestions option") !== null'));
		$this->client()->executeScript('document.getElementById("UID_search").dispatchEvent(new Event("change"));');
	}

	public function testTheNameOfTheOwnerOpensHisRights(): void
	{
		$this->login('admin');
		$this->visit('/playlists');

		$this->click('.results-body .UID a[href="/users/rights/2"]');
		$this->waitForVisible('#userRights');

		static::assertStringContainsString('anna', $this->text('main'));
		$this->assertNoErrors();
	}

	private function filter(): void
	{
		$this->client()->executeScript('window.beforeFilter = true;');
		$this->click('#submit_search');
		$this->client()->getWebDriver()->wait(5)->until(fn() => $this->client()->executeScript('return window.beforeFilter === undefined && document.readyState === "complete"'));
	}

	public function testTheAdminFiltersByTheOwnerAndTakesItBack(): void
	{
		$this->login('admin');
		$this->visit('/playlists');
		$all = $this->owners();
		static::assertGreaterThan(1, count($all));

		$this->type('anna');
		$this->filter();
		static::assertSame(['anna'], $this->owners());
		static::assertSame('anna', $this->client()->executeScript('return document.getElementById("UID_search").value'));

		// only a part of the name, nothing chosen
		$this->type('ern');
		$this->filter();
		static::assertSame(['bernd'], $this->owners());
		static::assertSame('ern', $this->client()->executeScript('return document.getElementById("UID_search").value'));

		$this->type('');
		$this->filter();
		static::assertSame($all, $this->owners());
		$this->assertNoErrors();
	}
}
