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

namespace Tests\Browser\Modules\Account;

use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The online help of the own account, in the language of the user.
 */
#[Group('browser')]
class AccountHelpTest extends BrowserTestCase
{
	public function testTheHelpFollowsTheTabsInTheLanguageOfTheUser(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->connection->update('user_main', ['locale' => 'de_DE'], ['UID' => 2]);
		$this->login('anna');
		$this->visit('/account/settings');
		$this->click('#helpButton');
		$this->waitForVisible('#helpPanel[lang="de"] #help-settings-password.current');
		static::assertSame('Mein Konto', $this->text('#helpPanel h1'));

		foreach (['two_factor', 'llm'] as $tab)
		{
			$this->click('.tab-button[data-tab="' . $tab . '"]');
			$this->waitForVisible('#help-settings-' . $tab . '.current');
		}
		$this->assertNoErrors();
	}
}
