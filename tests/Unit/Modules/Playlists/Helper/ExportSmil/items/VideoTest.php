<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

namespace Tests\Unit\Modules\Playlists\Helper\ExportSmil\items;

use App\Framework\Config\Config;
use App\Modules\Playlists\Helper\ExportSmil\items\Base;
use App\Modules\Playlists\Helper\ExportSmil\items\Video;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Conditional;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Properties;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Trigger;
use Exception;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class VideoTest extends TestCase
{
	private Config&Stub $configStub;
	private Properties&Stub $propertiesStub;
	private Trigger&Stub $beginStub;
	private Trigger&Stub $endStub;
	private Conditional&Stub $conditionalStub;
	private Video $video;

	/**
	 * @throws Exception|\PHPUnit\Framework\MockObject\Exception
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->configStub = $this->createStub(Config::class);
		$this->propertiesStub = $this->createStub(Properties::class);
		$this->beginStub       = $this->createStub(Trigger::class);
		$this->endStub         = $this->createStub(Trigger::class);
		$this->conditionalStub = $this->createStub(Conditional::class);

	}

	#[Group('units')]
	public function testGetSmilElementTag(): void
	{
		$this->beginStub->method('hasTriggers')->willReturn(false);
		$this->endStub->method('hasTriggers')->willReturn(false);
		$this->conditionalStub->method('determineExprAttribute')->willReturn('');
		$this->propertiesStub->method('getVolume')->willReturn('soundLevel="100"');

		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Sample Item', 'item_duration' => 500, 'flags' => 4, 'datasource' => 'file'];
		$this->video = new Video($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub);

		$this->video->setLink('/path/to/video.webm');

		$expected  = Base::TABSTOPS_TAG.'<video title="Sample Item" region="screen" src="path/to/video.webm" dur="500s" soundLevel="100">'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="logContentId" value="5-1" />'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="cacheControl" value="onlyIfCached" />'."\n";
		$expected .= Base::TABSTOPS_TAG.'</video>'."\n";

		static::assertSame($expected, $this->video->createSmilTag());
	}

	#[Group('units')]
	public function testGetSmilElementTagAsStream(): void
	{
		$this->beginStub->method('hasTriggers')->willReturn(false);
		$this->endStub->method('hasTriggers')->willReturn(false);
		$this->conditionalStub->method('determineExprAttribute')->willReturn('');
		$this->propertiesStub->method('getVolume')->willReturn('soundLevel="100"');

		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Sample Item', 'item_duration' => 500, 'flags' => 4, 'datasource' => 'stream'];
		$this->video = new Video($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub);

		$this->video->setLink('/path/to/video.webm');

		$expected  = Base::TABSTOPS_TAG.'<video title="Sample Item" region="screen" src="path/to/video.webm" dur="500s" soundLevel="100">'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="logContentId" value="5-1" />'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="stream" value="true" />'."\n";
		$expected .= Base::TABSTOPS_TAG.'</video>'."\n";

		static::assertSame($expected, $this->video->createSmilTag());
	}

	#[Group('units')]
	public function testAStreamOfTheMediapoolHasItsChecksumAsLogId(): void
	{
		$this->propertiesStub->method('getVolume')->willReturn('soundLevel="100"');
		$item = ['item_id' => 7, 'playlist_id' => 5, 'item_name' => 'Live', 'item_duration' => 0, 'flags' => 4, 'datasource' => 'stream', 'item_type' => 'mediapool', 'file_resource' => 'abc'];
		$this->video = new Video($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub);
		$this->video->setLink('https://acme.com/live');

		$expected  = Base::TABSTOPS_TAG.'<video title="Live" region="screen" src="https://acme.com/live" soundLevel="100">'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="logContentId" value="5-7-abc" />'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="stream" value="true" />'."\n";
		$expected .= Base::TABSTOPS_TAG.'</video>'."\n";

		static::assertSame($expected, $this->video->createSmilTag());
	}
}
