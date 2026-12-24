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
 * The admin chooses a firmware from the mediapool for an IAdea and removes it again. The directory 6 is the public one for firmware.
 */
#[Group('browser')]
class FirmwareSelectionTest extends BrowserTestCase
{
	private const string AGENT = 'ADAPI/1.0 (UUID:3f0cd56c-d511-486a-a8e1-9d2cefd78b3f; NAME:Eingang) SK8855-ADAPI/2.0.5 (MODEL:XMP-2200)';

	private function give(string $name, string $extension, string $mimeType): void
	{
		$this->connection->insert('mediapool_files', [
			'media_id' => $name, 'node_id' => 6, 'deleted' => 0, 'UID' => 1, 'upload_time' => '2026-12-01 10:00:00', 'checksum' => $name,
			'mimetype' => $mimeType, 'metadata' => '{"size":3}', 'filename' => $name . '.' . $extension, 'extension' => $extension, 'thumb_extension' => 'svg'
		]);
		file_put_contents($this->deployment()->directory() . '/var/storage/mediapool/originals/' . $name . '.' . $extension, 'abc');
	}

	private function folder(string $name): string
	{
		return "//span[contains(@class, 'wb-title') and text()='" . $name . "']";
	}

	private function pending(): string
	{
		return (string) $this->connection->fetchOne('SELECT commands FROM player');
	}

	public function testAFirmwareIsChosenStoredAndRemoved(): void
	{
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('mediapool/nodes.sql');
		$this->give('xmp-firmware', 'pkg', 'application/x-pkg');
		$this->give('picture', 'jpg', 'image/jpeg');
		$this->browser()->request('GET', '/smil-index?owner_id=2', ['headers' => ['User-Agent' => self::AGENT]]);
		$page = '/player/remote/' . $this->connection->fetchOne('SELECT player_id FROM player');

		$this->login('admin');
		$this->visit($page);
		$driver = $this->client()->getWebDriver();
		$this->waitForGone('.remove-firmware');
		$this->click('.choose-firmware');
		$this->waitForVisible('#mediaSelectorDialog');

		// the public directory has a sub directory for firmware
		$this->client()->waitFor($this->folder('public'), 10);
		$driver->findElement(WebDriverBy::xpath($this->folder('public') . "/preceding-sibling::i[contains(@class, 'wb-expander')]"))->click();
		$this->client()->waitFor($this->folder('firmware'), 10);
		$driver->findElement(WebDriverBy::xpath($this->folder('firmware')))->click();
		$this->waitForVisible('#mediaList .media-item');
		static::assertCount(1, $driver->findElements(WebDriverBy::cssSelector('#mediaList .media-item')));
		static::assertSame('xmp-firmware.pkg', $this->text('#mediaList .media-filename'));
		$this->click('#mediaList .media-item');
		$this->click('.apply-firmware');
		$this->waitForGone('#mediaSelectorDialog');
		static::assertSame('xmp-firmware.pkg', $this->text('#firmwareSelection output'));

		$this->click('input[value="update_firmware"]');
		$this->click('.tab-content[data-module="commands"] button[type="submit"]');
		$driver->wait(10)->until(fn() => $this->pending() === 'update_firmware');
		$this->visit($page);
		static::assertSame('xmp-firmware.pkg', $this->text('#firmwareSelection output'));

		$this->click('.remove-firmware');
		$this->click('.tab-content[data-module="commands"] button[type="submit"]');
		$driver->wait(10)->until(fn() => $this->pending() === '');
		$this->assertNoErrors();
	}
}
