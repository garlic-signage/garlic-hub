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
use App\Modules\Playlists\Helper\ExportSmil\items\Media;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Conditional;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Properties;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Trigger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class ConcreteMedia extends Media
{
	public function createSmilTag(): string
	{
		return 'mediaTag';
	}

	public function testCollectAttributes(): string
	{
		return $this->collectMediaAttributes();
	}

	public function testCollectParameters(): string
	{
		return $this->collectParameters();
	}

	public function testLogContent(): string
	{
		return $this->logContentParameter();
	}
}

class MediaTest extends TestCase
{
	private Config&Stub $configStub;
	private Trigger&Stub $beginStub;
	private Trigger&Stub $endStub;
	private Conditional&Stub $conditionalStub;
	private Properties&Stub $propertiesStub;
	private ConcreteMedia $concreteMedia;

	/**
	 * @throws Exception
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->configStub = $this->createStub(Config::class);
		$this->propertiesStub = $this->createStub(Properties::class);
		$this->beginStub = $this->createStub(Trigger::class);
		$this->endStub = $this->createStub(Trigger::class);
		$this->conditionalStub = $this->createStub(Conditional::class);

	}

	#[Group('units')]
	public function testGetPrefetchTag(): void
	{
		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Example Title', 'item_duration' => 1000, 'mimetype' => 'video/mp4'];
		$this->concreteMedia = new ConcreteMedia($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub,);

		$this->concreteMedia->setLink('/example/path');

		$result = $this->concreteMedia->getPrefetchTag();
		static::assertSame(Base::TABSTOPS_TAG . '<prefetch src="example/path" />' . "\n", $result);
	}

	#[Group('units')]
	public function testGetPrefetchTagWithWebsite(): void
	{
		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Example Title', 'item_duration' => 1000, 'mimetype' => 'text/html'];
		$this->concreteMedia = new ConcreteMedia($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub,);

		$this->concreteMedia->setLink('/example/path');

		static::assertEmpty($this->concreteMedia->getPrefetchTag());
	}

	#[Group('units')]
	public function testCollectMediaAttributes(): void
	{
		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Sample Item', 'item_duration' => 5000];
		$this->propertiesStub->method('getFit')->willReturn('fit="fill" ');
		$this->propertiesStub->method('getMediaAlign')->willReturn('align="center" ');
		$this->concreteMedia = new ConcreteMedia($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub,);

		$this->concreteMedia->setLink('/test/path');

		$result = $this->concreteMedia->testCollectAttributes();

		static::assertSame('title="Sample Item" region="screen" src="test/path" dur="5000s" fit="fill" align="center" ', $result);
	}

	#[Group('units')]
	public function testCollectMediaAttributesEmptyProperties(): void
	{
		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Sample Item', 'item_duration' => 5000];
		$this->propertiesStub->method('getFit')->willReturn('');
		$this->propertiesStub->method('getMediaAlign')->willReturn('');
		$this->concreteMedia = new ConcreteMedia($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub,);

		$this->concreteMedia->setLink('/empty/path');

		$result = $this->concreteMedia->testCollectAttributes();

		static::assertSame('title="Sample Item" region="screen" src="empty/path" dur="5000s" ', $result);
	}

	#[Group('units')]
	public function testCollectParametersWithFileDatasource(): void
	{
		$item = ['item_id' => 1, 'playlist_id' => 5, 'datasource' => 'file', 'flags' => 4];
		$this->concreteMedia = new ConcreteMedia($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub,);

		$result = $this->concreteMedia->testCollectParameters();

		static::assertSame(
			Base::TABSTOPS_PARAMETER . '<param name="logContentId" value="5-1" />' . "\n" . Base::TABSTOPS_PARAMETER . '<param name="cacheControl" value="onlyIfCached" />' . "\n",
			$result
		);
	}

	#[Group('units')]
	public function testCollectParametersWithNonFileDatasource(): void
	{
		$item = ['item_id' => 1, 'playlist_id' => 5, 'smil_playlist_item_id' => 123, 'datasource' => 'stream', 'flags' => 4];
		$this->concreteMedia = new ConcreteMedia($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub,);

		$result = $this->concreteMedia->testCollectParameters();

		static::assertSame(Base::TABSTOPS_PARAMETER . '<param name="logContentId" value="5-1" />' . "\n", $result);
	}

	/**
	 * Disabled and locked say nothing about the play log.
	 */
	#[Group('units')]
	public function testAMediumWhichIsNotLoggableIsNotInThePlayLog(): void
	{
		$this->concreteMedia = new ConcreteMedia($this->configStub, ['item_id' => 1, 'playlist_id' => 5, 'datasource' => 'stream', 'flags' => 3], $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub);

		static::assertSame('', $this->concreteMedia->testCollectParameters());
	}

	/**
	 * @return array<string,array{array<string,mixed>,string}>
	 */
	public static function logContents(): array
	{
		return [
			'a file of the mediapool' => [['item_type' => 'mediapool', 'file_resource' => 'abc"1'], '5-123-abc&quot;1'],
			'a template'              => [['item_type' => 'template', 'file_resource' => 'tpl/5.png'], '5-123'],
			'an address'              => [['item_type' => 'mediaurl', 'file_resource' => 'https://example.com'], '5-123'],
		];
	}

	/**
	 * The playlist and the item, and the file which is known without them.
	 *
	 * @param array<string,mixed> $item
	 */
	#[Group('units')]
	#[DataProvider('logContents')]
	public function testEveryMediumHasItsNameInThePlayLog(array $item, string $expected): void
	{
		$this->concreteMedia = new ConcreteMedia($this->configStub, $item + ['item_id' => 123, 'playlist_id' => 5, 'flags' => 4], $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub);

		static::assertSame(Base::TABSTOPS_PARAMETER . '<param name="logContentId" value="' . $expected . '" />' . "\n", $this->concreteMedia->testLogContent());
	}
}
