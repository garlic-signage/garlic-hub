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
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The admin changes the accent color and takes a logo from the mediapool: every page has them, the login page, too.
 * The directory 6 is the public one for firmware.
 */
#[Group('browser')]
class DesignTest extends BrowserTestCase
{
	private function folder(string $name): string
	{
		return "//span[contains(@class, 'wb-title') and text()='" . $name . "']";
	}

	private function accentColor(): string
	{
		return trim((string) $this->client()->executeScript('return getComputedStyle(document.documentElement).getPropertyValue("--gh-accent-color")'));
	}

	public function testTheColorAndTheLogoAreOnEveryPage(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('mediapool/nodes.sql');
		$this->connection->insert('mediapool_files', [
			'media_id' => 'logo', 'node_id' => 6, 'deleted' => 0, 'UID' => 1, 'upload_time' => '2026-12-01 10:00:00', 'checksum' => 'logo',
			'mimetype' => 'image/svg+xml', 'metadata' => '{"size":3}', 'filename' => 'logo.svg', 'extension' => 'svg', 'thumb_extension' => 'svg'
		]);
		file_put_contents($this->deployment()->directory() . '/var/storage/mediapool/originals/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><circle cx="50" cy="50" r="50" fill="#c00000"/></svg>');

		$this->login('admin');
		$this->visit('/system/design');
		$driver = $this->client()->getWebDriver();
		static::assertSame('#007a50', $this->accentColor());
		$this->waitForGone('.design-image .remove-image');
		$this->client()->executeScript('document.getElementById("design_accent_color").value = "#ffcc00"');

		$this->click('.design-image .choose-image');
		$this->waitForVisible('#mediaSelectorDialog');
		$this->client()->waitFor($this->folder('public'), 10);
		$driver->findElement(WebDriverBy::xpath($this->folder('public') . "/preceding-sibling::i[contains(@class, 'wb-expander')]"))->click();
		$this->client()->waitFor($this->folder('firmware'), 10);
		$driver->findElement(WebDriverBy::xpath($this->folder('firmware')))->click();
		$this->click('#mediaList .media-item');
		$this->click('.apply-image');
		$this->waitForGone('#mediaSelectorDialog');
		$this->click('#systemDesign button[type="submit"]');

		$driver->wait(10)->until(fn() => $this->accentColor() === '#ffcc00');
		static::assertSame('/var/branding/logo-1.svg', $this->client()->executeScript('return document.querySelector("img.logo").getAttribute("src")'));
		$this->assertNoErrors();

		$this->visit('/logout');
		$this->visit('/login');
		static::assertSame('#ffcc00', $this->accentColor());
		static::assertStringContainsString('/var/branding/logo-1.svg', (string) $this->client()->executeScript('return getComputedStyle(document.querySelector("#login_form fieldset"), "::before").backgroundImage'));
		$this->assertNoErrors();
	}

	public function testThePreviewShowsTheIdOfThePlayerAtTheChosenPosition(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->login('admin');
		$this->visit('/system/design');
		$this->waitForGone('.player-preview-area');

		$this->client()->executeScript('document.getElementById("design_show_player_id").click()');
		$this->waitForVisible('.player-preview-area');
		$this->client()->executeScript('for (const [name, value] of [["text_position", "top"], ["text_align", "right"]]) {const field = document.querySelector(`[name=${name}]`); field.value = value; field.dispatchEvent(new Event("input", {bubbles: true}));}');

		/** @var array{float,float} $distance */
		$distance = $this->client()->executeScript('const image = document.querySelector(".player-preview img").getBoundingClientRect(), box = document.querySelector(".player-preview-area span").getBoundingClientRect(); return [image.right - box.right, box.top - image.top];');
		static::assertEqualsWithDelta(9, $distance[0], 1.5);
		static::assertEqualsWithDelta(9, $distance[1], 1.5);

		$this->click('#systemDesign button[type="submit"]');
		$this->client()->waitFor('option[value="right"][selected]', 10);
		$this->assertNoErrors();
	}
}
