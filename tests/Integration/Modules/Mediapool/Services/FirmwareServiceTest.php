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

namespace Tests\Integration\Modules\Mediapool\Services;

use App\Framework\Config\Config;
use App\Framework\Config\IniConfigLoader;
use App\Modules\Mediapool\Services\FirmwareService;
use App\Modules\Mediapool\Services\MediaService;
use App\Shared\Firmware\FirmwareProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Integration\Support\ContainerTestCase;

/**
 * Which files of the mediapool a user can choose as firmware. The directories: 6 is public, 8 belongs to anna (2),
 * 11 to bernd (3).
 */
#[Group('acl')]
class FirmwareServiceTest extends ContainerTestCase
{
	private string $directory;

	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('mediapool/nodes.sql');
		$this->directory = sys_get_temp_dir() . '/garlic-hub-firmware-' . bin2hex(random_bytes(4));
		mkdir($this->directory . '/var/storage/mediapool/originals', 0775, true);
	}

	protected function tearDown(): void
	{
		array_map(unlink(...), glob($this->directory . '/var/storage/mediapool/originals/*') ?: []);
		foreach (['/var/storage/mediapool/originals', '/var/storage/mediapool', '/var/storage', '/var', ''] as $directory)
			rmdir($this->directory . $directory);
		parent::tearDown();
	}

	private function service(): FirmwareService
	{
		$config = new Config(new IniConfigLoader(dirname(__DIR__, 5) . '/config/settings'), ['systemDir' => $this->directory], []);

		return new FirmwareService($this->container->get(MediaService::class), $config);
	}

	private function give(string $mediaId, int $nodeId, string $extension, string $time, int $deleted = 0): void
	{
		$this->connection->insert('mediapool_files', [
			'media_id' => $mediaId, 'node_id' => $nodeId, 'deleted' => $deleted, 'UID' => 1, 'upload_time' => $time,
			'checksum' => 'c' . $mediaId, 'mimetype' => 'x', 'filename' => $mediaId . '.' . $extension, 'extension' => $extension
		]);
		file_put_contents($this->directory . '/var/storage/mediapool/originals/c' . $mediaId . '.' . $extension, 'content of ' . $mediaId);
	}

	public function testTheContainerGivesTheFirmwareOfTheMediapool(): void
	{
		static::assertInstanceOf(FirmwareService::class, $this->container->get(FirmwareProvider::class));
	}

	public function testOnlyReadablePackagesAreOfferedTheNewestFirst(): void
	{
		$this->give('old', 6, 'apk', '2026-01-01 10:00:00');
		$this->give('own', 8, 'pkg', '2026-03-01 10:00:00');
		$this->give('zip', 6, 'zip', '2026-02-01 10:00:00');
		$this->give('picture', 6, 'jpg', '2026-02-01 10:00:00');
		$this->give('deleted', 6, 'apk', '2026-02-01 10:00:00', 1);
		$this->give('bernd', 11, 'apk', '2026-02-01 10:00:00');

		$this->actingAs(2);
		static::assertSame(['own.pkg', 'zip.zip', 'old.apk'], array_column($this->service()->listFirmware(), 'filename'));

		$this->actingAs(1);
		static::assertContains('bernd.apk', array_column($this->service()->listFirmware(), 'filename'));
	}

	public function testTheFirmwareHasTheSizeAndTheMd5OfItsFile(): void
	{
		$this->give('own', 8, 'pkg', '2026-03-01 10:00:00');
		$this->actingAs(2);

		static::assertSame(
			['media_id' => 'own', 'filename' => 'own.pkg', 'checksum' => 'cown', 'extension' => 'pkg', 'size' => 14, 'md5' => md5('content of own')],
			$this->service()->findFirmware('own')
		);
	}

	public function testWhatIsNoReadableFirmwareIsNotFound(): void
	{
		$this->give('picture', 8, 'jpg', '2026-02-01 10:00:00');
		$this->give('bernd', 11, 'apk', '2026-02-01 10:00:00');
		$this->give('gone', 8, 'apk', '2026-02-01 10:00:00');
		unlink($this->directory . '/var/storage/mediapool/originals/cgone.apk');
		$this->actingAs(2);

		foreach (['picture', 'bernd', 'gone', 'unknown', ''] as $mediaId)
			static::assertNull($this->service()->findFirmware($mediaId), $mediaId);
	}
}
