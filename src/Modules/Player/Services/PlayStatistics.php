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

namespace App\Modules\Player\Services;

use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\ContentId;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Repositories\ReportContentRepository;
use App\Modules\Playlists\Helper\Compose\ItemThumbnailResolver;
use App\Modules\Playlists\Helper\ItemType;
use Doctrine\DBAL\Exception;

/**
 * The plays of a player, a playlist or a file with the names of the media and playlists.
 */
readonly class PlayStatistics
{
	public function __construct(private ReportContentRepository $contentRepository, private ItemThumbnailResolver $itemThumbnailResolver) {}

	/**
	 * @param list<array{content_id: string, plays: int, duration_s: int}> $plays
	 * @param array<string,int> $counts period => plays
	 * @return array{contents: list<array{content_id: string, name: string, checksum: string, thumb_extension: string, item_thumbnail: string, plays: int, duration_s: int, percent: float}>, periods: array<string,int>}
	 * @throws CoreException
	 * @throws Exception
	 */
	public function prepare(array $plays, array $counts, ReportPeriod $period): array
	{
		$sums  = $this->sumPerMedium($plays);
		$total = max(1, array_sum(array_column($sums, 'plays')));
		$names = $this->describe(array_column($sums, 'content_id'));

		$contents = [];
		foreach ($sums as $medium => $sum)
			$contents[] = ['content_id' => (string) $medium] + $names[$sum['content_id']] + ['plays' => $sum['plays'], 'duration_s' => $sum['duration_s'], 'percent' => 100 * $sum['plays'] / $total];

		return ['contents' => $contents, 'periods' => $this->preparePeriods($counts, $period)];
	}

	/**
	 * @param array<string,int> $counts period => plays
	 * @return array<string,int> label => plays, the ones without a play, too
	 */
	public function preparePeriods(array $counts, ReportPeriod $period): array
	{
		$periods = [];
		foreach ($period->steps() as $name => $label)
			$periods[$label] = ($periods[$label] ?? 0) + ($counts[$name] ?? 0);

		return $periods;
	}

	/**
	 * The plays of a file per playlist, the most plays first.
	 *
	 * @param list<array{content_id: string, plays: int, duration_s: int}> $plays
	 * @return list<array{playlist_id: int, name: string, plays: int, duration_s: int, percent: float}> 0 for the older ids without a playlist
	 * @throws Exception
	 */
	public function sumPerPlaylist(array $plays): array
	{
		$sums = [];
		foreach ($plays as $play)
		{
			$playlistId = ContentId::of($play['content_id'])->playlistId;
			$sums[$playlistId] ??= ['plays' => 0, 'duration_s' => 0];
			$sums[$playlistId]['plays']      += $play['plays'];
			$sums[$playlistId]['duration_s'] += $play['duration_s'];
		}

		$total = max(1, array_sum(array_column($sums, 'plays')));
		$names = $this->contentRepository->findPlaylistNames(array_keys($sums));
		$rows  = [];
		foreach ($sums as $playlistId => $sum)
			$rows[] = ['playlist_id' => $playlistId, 'name' => $names[$playlistId] ?? ($playlistId === 0 ? '' : '#' . $playlistId)] + $sum + ['percent' => 100 * $sum['plays'] / $total];
		usort($rows, static fn(array $a, array $b): int => [$b['plays'], $a['name']] <=> [$a['plays'], $b['name']]);

		return $rows;
	}

	/**
	 * @param list<string> $contentIds
	 * @return array<string,array{name: string, checksum: string, thumb_extension: string, item_thumbnail: string}>
	 * @throws CoreException
	 * @throws Exception
	 */
	public function describe(array $contentIds): array
	{
		$ids = [];
		foreach ($contentIds as $contentId)
			$ids[$contentId] = ContentId::of($contentId);

		$media = $this->contentRepository->findMedia(array_values(array_unique(array_filter(array_column($ids, 'checksum'), static fn(string $checksum): bool => $checksum !== ''))));
		$items = $this->contentRepository->findItems(array_values(array_unique(array_filter(array_column($ids, 'itemId')))));

		$contents = [];
		foreach ($ids as $contentId => $id)
		{
			$name = $media[$id->checksum]['name'] ?? $items[$id->itemId]['item_name'] ?? '';
			$contents[$contentId] = [
				'name'            => $name !== '' ? $name : (strlen($id->medium) > 20 ? substr($id->medium, 0, 12) . '…' : $id->medium),
				'checksum'        => isset($media[$id->checksum]) ? $id->checksum : '',
				'thumb_extension' => $media[$id->checksum]['thumb_extension'] ?? '',
				'item_thumbnail'  => $this->resolveTemplateThumbnail($items[$id->itemId] ?? null)
			];
		}

		return $contents;
	}

	/**
	 * The image of the content which the item has now, not the one it had when it was played.
	 *
	 * @param array{item_id: int, item_name: string, item_type: string, content_data: string}|null $item
	 * @return string the url, empty without an image
	 * @throws CoreException
	 */
	private function resolveTemplateThumbnail(?array $item): string
	{
		if ($item === null || $item['item_type'] !== ItemType::TEMPLATE->value)
			return '';

		$thumbnail = $this->itemThumbnailResolver->resolve($item);

		return $thumbnail !== null && is_file($thumbnail['path']) ? $thumbnail['url'] : '';
	}

	/**
	 * A file has an id for every item it is in.
	 *
	 * @param list<array{content_id: string, plays: int, duration_s: int}> $plays
	 * @return array<array-key,array{content_id: string, plays: int, duration_s: int}> medium => sum with one of the ids, the most played first
	 */
	private function sumPerMedium(array $plays): array
	{
		$sums = [];
		foreach ($plays as $play)
		{
			$medium = ContentId::of($play['content_id'])->medium;
			$sums[$medium] ??= ['content_id' => $play['content_id'], 'plays' => 0, 'duration_s' => 0];
			$sums[$medium]['plays']      += $play['plays'];
			$sums[$medium]['duration_s'] += $play['duration_s'];
		}
		uasort($sums, static fn(array $a, array $b): int => $b['plays'] <=> $a['plays']);

		return $sums;
	}
}
