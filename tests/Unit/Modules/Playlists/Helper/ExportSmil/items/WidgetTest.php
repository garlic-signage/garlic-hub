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
use App\Modules\Playlists\Helper\ExportSmil\items\Widget;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Conditional;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Properties;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Trigger;
use Exception;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class WidgetTest extends TestCase
{
	private Config&Stub $configStub;
	private Properties&Stub $propertiesStub;
	private Trigger&Stub $beginStub;
	private Trigger&Stub $endStub;
	private Conditional&Stub $conditionalStub;

	private Widget $widget;

	/**
	 * @throws Exception|\PHPUnit\Framework\MockObject\Exception
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->configStub      = $this->createStub(Config::class);
		$this->propertiesStub  = $this->createStub(Properties::class);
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

		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Sample widget', 'item_duration' => 50, 'flags' => 4, 'datasource' => 'file'];
		$this->widget = new Widget($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub);

		$this->widget->setLink('/path/to/widget.wgt');

		$expected  = Base::TABSTOPS_TAG.'<ref title="Sample widget" region="screen" src="path/to/widget.wgt" dur="50s"  type="application/widget">'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="logContentId" value="5-1" />'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="cacheControl" value="onlyIfCached" />'."\n";
		$expected .= Base::TABSTOPS_TAG.'</ref>'."\n";

		static::assertSame($expected, $this->widget->createSmilTag());
	}

	#[Group('units')]
	public function testGetSmilElementTagWithContentData(): void
	{
		$this->beginStub->method('hasTriggers')->willReturn(false);
		$this->endStub->method('hasTriggers')->willReturn(false);
		$this->conditionalStub->method('determineExprAttribute')->willReturn('');
		$this->propertiesStub->method('getVolume')->willReturn('soundLevel="100"');

		$contentData = ['key' => 'value', 'key2' => 'value2'];
		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Sample widget', 'item_duration' => 50, 'flags' => 4, 'datasource' => 'file', 'content_data' => $contentData];
		$this->widget = new Widget($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub);

		$this->widget->setLink('/path/to/widget.wgt');

		$expected  = Base::TABSTOPS_TAG.'<ref title="Sample widget" region="screen" src="path/to/widget.wgt" dur="50s"  type="application/widget">'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="logContentId" value="5-1" />'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="cacheControl" value="onlyIfCached" />'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="key" value="value" />'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="key2" value="value2" />'."\n";
		$expected .= Base::TABSTOPS_TAG.'</ref>'."\n";

		static::assertSame($expected, $this->widget->createSmilTag());
	}

	#[Group('units')]
	public function testGetSmilElementTagWithContentDataFails(): void
	{
		$this->beginStub->method('hasTriggers')->willReturn(false);
		$this->endStub->method('hasTriggers')->willReturn(false);
		$this->conditionalStub->method('determineExprAttribute')->willReturn('');
		$this->propertiesStub->method('getVolume')->willReturn('soundLevel="100"');

		$contentData = 'stuff';
		$item = ['item_id' => 1, 'playlist_id' => 5, 'item_name' => 'Sample widget', 'item_duration' => 50, 'flags' => 4, 'datasource' => 'file', 'content_data' => $contentData];
		$this->widget = new Widget($this->configStub, $item, $this->propertiesStub, $this->beginStub, $this->endStub, $this->conditionalStub);

		$this->widget->setLink('/path/to/widget.wgt');

		$expected  = Base::TABSTOPS_TAG.'<ref title="Sample widget" region="screen" src="path/to/widget.wgt" dur="50s"  type="application/widget">'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="logContentId" value="5-1" />'."\n";
		$expected .= Base::TABSTOPS_PARAMETER.'<param name="cacheControl" value="onlyIfCached" />'."\n";
		$expected .= Base::TABSTOPS_TAG.'</ref>'."\n";

		static::assertSame($expected, $this->widget->createSmilTag());
	}

}
