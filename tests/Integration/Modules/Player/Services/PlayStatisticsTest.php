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

namespace Tests\Integration\Modules\Player\Services;

use App\Framework\Media\MediaUrlSigner;
use App\Modules\Player\Helper\Reports\TemplatePreparer;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Repositories\ReportContentRepository;
use App\Modules\Player\Services\PlayStatistics;
use App\Modules\Playlists\Helper\Compose\ItemThumbnailResolver;
use App\Modules\Playlists\Helper\TemplateItemName;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Tests\Integration\Support\ContainerTestCase;
use Tests\Integration\Support\MediaWorkspace;

/**
 * Items 1 and 2 come from the same template, 3 is a template without an image and 4 an external medium.
 */
#[Group('acl')]
class PlayStatisticsTest extends ContainerTestCase
{
	private MediaWorkspace $workspace;
	private PlayStatistics $statistics;

	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('acl/users.sql');
		$this->workspace = new MediaWorkspace();
		mkdir($this->thumbDirectory(), 0775, true);
		foreach ([1 => 'template', 2 => 'template', 3 => 'template', 4 => 'media_url'] as $id => $type)
			$this->connection->insert('playlists_items', ['item_id' => $id, 'playlist_id' => 7, 'UID' => 2, 'item_type' => $type, 'file_resource' => '1', 'item_name' => 'Item ' . $id, 'content_data' => 'old']);
		foreach ([1, 2, 4] as $id)
			$this->saveImage($id, 'old', 'jpg');

		$this->statistics = new PlayStatistics(
			$this->container->get(ReportContentRepository::class),
			new ItemThumbnailResolver($this->workspace->config, $this->container->get(MediaUrlSigner::class), $this->container->get(TemplateItemName::class))
		);
	}

	protected function tearDown(): void
	{
		$this->workspace->remove();
		parent::tearDown();
	}

	private function thumbDirectory(): string
	{
		return $this->workspace->dir . '/var/storage/playlists/items/thumbs';
	}

	private function saveImage(int $itemId, string $content, string $extension): void
	{
		file_put_contents($this->thumbDirectory() . '/' . $this->container->get(TemplateItemName::class)->build($itemId, $content) . '.' . $extension, 'image');
	}

	/**
	 * @param list<string> $contentIds
	 * @return array<string,string> name => the path of the image in the table, empty without one
	 */
	private function images(array $contentIds): array
	{
		$plays = array_map(static fn(string $contentId): array => ['content_id' => $contentId, 'plays' => 1, 'duration_s' => 10], $contentIds);
		$data  = $this->container->get(TemplatePreparer::class)->prepareStatistics($this->statistics->prepare($plays, [], ReportPeriod::of('2026-12-23', '2026-12-24', new DateTimeImmutable('2026-12-24'))));

		$images = [];
		foreach ($data['statistics'][0]['row'] as $row)
			$images[$row['NAME']] = (string) parse_url($row['thumbnail'][0]['URL'] ?? '', PHP_URL_PATH);

		return $images;
	}

	private function pathOf(int $itemId, string $content, string $extension): string
	{
		return (string) parse_url($this->container->get(MediaUrlSigner::class)->itemThumbUrl($this->container->get(TemplateItemName::class)->build($itemId, $content), $extension), PHP_URL_PATH);
	}

	public function testEveryItemOfATemplateHasItsOwnRowAndImage(): void
	{
		static::assertSame(
			['Item 1' => $this->pathOf(1, 'old', 'jpg'), 'Item 2' => $this->pathOf(2, 'old', 'jpg')],
			$this->images(['7-1', '7-2', 'item1'])
		);
	}

	public function testAChangedItemShowsItsCurrentImage(): void
	{
		$this->connection->update('playlists_items', ['content_data' => 'new'], ['item_id' => 1]);
		$this->saveImage(1, 'new', 'png');

		static::assertSame(['Item 1' => $this->pathOf(1, 'new', 'png')], $this->images(['7-1']));
	}

	public function testWithoutAnImageOrItemAndForOtherMediaThereIsNoImage(): void
	{
		static::assertSame(['Item 3' => '', 'Item 4' => '', 'item99' => ''], $this->images(['7-3', '7-4', '7-99']));
	}
}
