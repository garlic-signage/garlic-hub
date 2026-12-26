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

use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The online help of the templates, the settings and the administration opens at the section of the page.
 */
#[Group('browser')]
class AdministrationHelpTest extends BrowserTestCase
{
	public function testEveryPageOfTheAdministrationHasItsSection(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->login('admin');
		foreach (['/administration', '/users', '/templates'] as $page)
		{
			$this->visit($page);
			if ($page === '/administration')
				$this->click('#helpButton');
			$this->waitForVisible('#helpPanel h1');
			static::assertSame(0, $this->client()->executeScript('return document.querySelectorAll("#helpPanel .current").length'), $page);
		}

		$sections = ['/users/new' => 'new', '/users/edit/2' => 'edit', '/users/rights/2' => 'rights', '/users/sso/new' => 'sso', '/users/llm' => 'llm', '/system/audit' => 'audit', '/templates/settings/canvas' => 'settings'];
		foreach ($sections as $page => $section)
		{
			$this->visit($page);
			$this->waitForVisible('#help-' . $section . '.current');
		}

		$this->visit('/system/settings');
		foreach (['mediapool', 'player', 'playlists', 'users', 'system'] as $module)
		{
			$this->click('.tab-button[data-tab="' . $module . '"]');
			$this->waitForVisible('#help-settings-' . $module . '.current');
		}
		$this->assertNoErrors();
	}

	/**
	 * The editor is the same page for a template and for the item of a playlist.
	 */
	public function testTheTemplateEditorHasTheSameHelpInAPlaylist(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('templates/templates.sql');
		$this->loadFixture('playlists/playlists.sql');
		$this->loadFixture('playlists/items.sql');
		$pack = json_decode((string) file_get_contents(dirname(__DIR__, 4) . '/resources/templates/fabric/welcome_landscape.json'), true);
		static::assertIsArray($pack);
		$content = (string) json_encode($pack['content']);
		$this->connection->update('templates', ['content' => $content], ['template_id' => 1]);
		$this->connection->update('playlists_items', ['content_data' => $content], ['item_id' => 5]);
		$this->login('admin');

		$this->visit('/templates/composer/1');
		$this->waitForGone('#waitOverlay');
		$this->click('#helpButton');
		$this->waitForVisible('#help-composer.current');

		$this->visit('/playlist-item/composer/5');
		$this->waitForGone('#waitOverlay');
		$this->waitForVisible('#help-composer.current');
		$this->assertNoErrors();
	}
}
