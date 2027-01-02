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
use DateTimeZone;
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

	private function saveMedium(string $checksum, string $name): void
	{
		$this->connection->insert('mediapool_files', ['media_id' => 'm-' . $checksum, 'node_id' => 1, 'UID' => 2, 'checksum' => $checksum, 'mimetype' => 'image/png', 'filename' => $name, 'extension' => 'png', 'thumb_extension' => 'png']);
	}

	private function period(string $from, string $until): ReportPeriod
	{
		return ReportPeriod::of($from, $until, new DateTimeImmutable('2026-12-24', new DateTimeZone('Europe/Berlin')));
	}

	/**
	 * A file is one row, whatever playlist and item it was played in, and has its own name, not the one of an item.
	 * The older ids are the checksum only, also one of digits.
	 */
	public function testAFileIsSummedUpAndTheMostPlayedComesFirst(): void
	{
		$this->saveMedium('abc', 'lobby.png');
		$plays = [
			['content_id' => '12345', 'plays' => 1, 'duration_s' => 5],
			['content_id' => '7-4-abc', 'plays' => 2, 'duration_s' => 20],
			['content_id' => '7-3', 'plays' => 2, 'duration_s' => 7],
			['content_id' => '8-1-abc', 'plays' => 3, 'duration_s' => 31],
		];

		$contents = $this->statistics->prepare($plays, [], $this->period('2026-12-24', '2026-12-24'))['contents'];

		static::assertEquals([62.5, 25, 12.5], array_column($contents, 'percent'));
		static::assertSame([
			['content_id' => 'abc', 'name' => 'lobby.png', 'checksum' => 'abc', 'thumb_extension' => 'png', 'item_thumbnail' => '', 'plays' => 5, 'duration_s' => 51],
			['content_id' => 'item3', 'name' => 'Item 3', 'checksum' => '', 'thumb_extension' => '', 'item_thumbnail' => '', 'plays' => 2, 'duration_s' => 7],
			['content_id' => '12345', 'name' => '12345', 'checksum' => '', 'thumb_extension' => '', 'item_thumbnail' => '', 'plays' => 1, 'duration_s' => 5],
		], array_map(static fn(array $content): array => array_diff_key($content, ['percent' => true]), $contents));
	}

	public function testASinglePlayIsEverything(): void
	{
		$plays = [['content_id' => '7-4', 'plays' => 1, 'duration_s' => 10]];

		static::assertEquals([100], array_column($this->statistics->prepare($plays, [], $this->period('2026-12-24', '2026-12-24'))['contents'], 'percent'));
		static::assertEquals([100], array_column($this->statistics->sumPerPlaylist($plays), 'percent'));
	}

	/**
	 * A file which is not in the media pool any more has the name of its item, without one only its checksum: a long one is cut.
	 */
	public function testAFileWhichIsGoneStillHasAName(): void
	{
		$names = array_column($this->statistics->describe(['7-4-abcdefghijklmnopqrstu', '7-99-abcdefghijklmnopqrst', '7-99-abcdefghijklmnopqrstu']), 'name');

		static::assertSame(['Item 4', 'abcdefghijklmnopqrst', 'abcdefghijkl…'], $names);
	}

	public function testTheDaysWithoutAPlayAreInThePeriodsToo(): void
	{
		static::assertSame(
			['2026-12-21' => 0, '2026-12-22' => 4, '2026-12-23' => 0, '2026-12-24' => 1],
			$this->statistics->prepare([], ['2026-12-22' => 4, '2026-12-24' => 1], $this->period('2026-12-21', '2026-12-24'))['periods']
		);
	}

	/**
	 * At the end of the summer time the hour from 2 to 3 comes twice: both are one bar.
	 */
	public function testTheHourWhichComesTwiceIsSummedUp(): void
	{
		$periods = $this->statistics->preparePeriods(['2026-10-25T00:00:00Z' => 3, '2026-10-25T01:00:00Z' => 2, '2026-10-25T02:00:00Z' => 9], $this->period('2026-10-25', '2026-10-25'));

		static::assertCount(24, $periods);
		static::assertSame(['01:00' => 0, '02:00' => 5, '03:00' => 9], array_slice($periods, 1, 3));
	}

	/**
	 * The most plays first, then by name. A deleted playlist has its number, the older ids have no playlist.
	 */
	public function testThePlaysOfAFilePerPlaylist(): void
	{
		foreach ([7 => 'Lobby', 8 => 'Bar'] as $id => $name)
			$this->connection->insert('playlists', ['playlist_id' => $id, 'UID' => 2, 'playlist_name' => $name]);

		$rows = $this->statistics->sumPerPlaylist([
			['content_id' => 'abc', 'plays' => 1, 'duration_s' => 3],
			['content_id' => '7-1-abc', 'plays' => 1, 'duration_s' => 10],
			['content_id' => '8-3-abc', 'plays' => 2, 'duration_s' => 21],
			['content_id' => '7-2-abc', 'plays' => 1, 'duration_s' => 12],
			['content_id' => '99-5-abc', 'plays' => 3, 'duration_s' => 30],
		]);

		static::assertEquals([37.5, 25, 25, 12.5], array_column($rows, 'percent'));
		static::assertSame([
			['playlist_id' => 99, 'name' => '#99', 'plays' => 3, 'duration_s' => 30],
			['playlist_id' => 8, 'name' => 'Bar', 'plays' => 2, 'duration_s' => 21],
			['playlist_id' => 7, 'name' => 'Lobby', 'plays' => 2, 'duration_s' => 22],
			['playlist_id' => 0, 'name' => '', 'plays' => 1, 'duration_s' => 3],
		], array_map(static fn(array $row): array => array_diff_key($row, ['percent' => true]), $rows));
	}
}
