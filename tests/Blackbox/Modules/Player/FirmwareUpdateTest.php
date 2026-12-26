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

namespace Tests\Blackbox\Modules\Player;

use PHPUnit\Framework\Attributes\Group;
use Tests\Blackbox\Modules\Mediapool\MediapoolTestCase;

/**
 * The whole way of a firmware over the net: an admin uploads it and chooses it for an IAdea, the player asks for its
 * index, fetches the task list and gets the file.
 */
#[Group('blackbox')]
class FirmwareUpdateTest extends MediapoolTestCase
{
	private const string UUID  = '3f0cd56c-d511-486a-a8e1-9d2cefd78b3f';
	private const string AGENT = 'ADAPI/1.0 (UUID:3f0cd56c-d511-486a-a8e1-9d2cefd78b3f; NAME:Eingang) SK8855-ADAPI/2.0.5 (MODEL:XMP-2200)';

	/**
	 * The thumbnail of a package is an icon of the hub.
	 */
	protected static function withAssets(): bool
	{
		return true;
	}

	public function testAnIadeaGetsTheFirmwareWhichTheAdminHasChosen(): void
	{
		$content = random_bytes(3000);
		$player  = ['headers' => ['User-Agent' => self::AGENT]];
		$this->browser()->request('GET', '/smil-index?owner_id=2', $player);
		$playerId = (string) $this->connection->fetchOne('SELECT player_id FROM player WHERE uuid = ?', [self::UUID]);

		$admin = $this->browser();
		$admin->login('admin', 'Test1234!');
		$answer = $this->json($this->upload('firmware.pkg', $content, 6, $admin, mime: 'application/octet-stream'));
		static::assertTrue($answer['success'] ?? false, json_encode($answer, JSON_THROW_ON_ERROR));

		$page = '/player/device-management/' . $playerId;
		$list = $this->json($admin->get('/async/mediapool/media/list/6?filter=firmware'));
		static::assertSame([$answer['media_id']], array_column($list['media_list'], 'media_id'));
		$stored = $admin->post('/player/device-management/commands', ['csrf_token' => $admin->csrfToken($page), 'player_id' => $playerId, 'command' => 'update_firmware', 'firmware' => $answer['media_id']]);
		static::assertSame($page . '#commands', $stored->getHeaderLine('Location'));

		$list = $this->browser()->request('GET', '/smil-index/' . self::UUID . '/task_scheduler.xml', $player);
		static::assertSame(200, $list->getStatusCode());
		$xml = simplexml_load_string((string) $list->getBody());
		static::assertInstanceOf(\SimpleXMLElement::class, $xml);
		$task = $xml->timedTaskList->firmwareUpdate;

		$file = $this->browser()->request('GET', (string) $task->sourceURI, $player);
		static::assertSame(200, $file->getStatusCode());
		static::assertSame($content, (string) $file->getBody());
		static::assertSame(md5($content), (string) $task->contentChecksum);
		static::assertSame('3000', (string) $task->contentLength);
		// the command is done, the file stays for another try
		$html = (string) $admin->get($page)->getBody();
		static::assertStringContainsString('<output>firmware.pkg', $html);
		static::assertStringNotContainsString('name="cancel" value="update_firmware"', $html);
	}
}
