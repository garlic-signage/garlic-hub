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
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Reports\Sources\ReportSource;
use App\Modules\Playlists\Contracts\PlaylistReportsInterface;
use App\Modules\Playlists\Services\NestedPlaylists;
use Doctrine\DBAL\Exception;

/**
 * What the players played of a playlist and the ones in it. Only the players the user may edit count.
 */
readonly class PlaylistReportService implements PlaylistReportsInterface
{
	public const array TABS = ['statistics', 'players'];

	public function __construct(
		private PlayerReportService $reportService,
		private ReportSource $source,
		private PlayStatistics $statistics,
		private NestedPlaylists $nestedPlaylists
	) {}

	public function isAvailable(): bool
	{
		return in_array('statistics', $this->reportService->tabs(), true);
	}

	/**
	 * @param list<string> $uuids
	 * @return array{contents: list<array{content_id: string, name: string, checksum: string, thumb_extension: string, plays: int, duration_s: int, percent: float}>, periods: array<string,int>}
	 * @throws CoreException
	 * @throws Exception
	 */
	public function findStatistics(int $playlistId, array $uuids, ReportPeriod $period): array
	{
		$playlistIds = $this->nestedPlaylists->findIds($playlistId);
		$plays       = [];
		$counts      = [];
		foreach (array_chunk($uuids, ReportSource::MAX_PLAYERS) as $chunk)
		{
			$found = $this->source->findPlaylistPlays($chunk, $playlistIds, $period);
			if ($found === [])
				continue;

			array_push($plays, ...$found);
			foreach ($this->source->findPlaylistPlaysPerPeriod($chunk, $playlistIds, $period) as $name => $count)
				$counts[$name] = ($counts[$name] ?? 0) + $count;
		}

		return $this->statistics->prepare($plays, $counts, $period);
	}

	/**
	 * @param array<string,array{player_id: int, name: string, location: string}> $players UUID => player
	 * @return list<array{player_id: int, name: string, location: string, plays: int, duration_s: int, percent: float}> the ones with a play, the most plays first
	 * @throws CoreException
	 * @throws Exception
	 */
	public function findPlayers(int $playlistId, array $players, ReportPeriod $period): array
	{
		$playlistIds = $this->nestedPlaylists->findIds($playlistId);
		$plays       = [];
		foreach (array_chunk(array_map(strval(...), array_keys($players)), ReportSource::MAX_PLAYERS) as $chunk)
			array_push($plays, ...$this->source->findPlaylistPlaysPerPlayer($chunk, $playlistIds, $period));

		$total = max(1, array_sum(array_column($plays, 'plays')));
		$rows  = [];
		foreach ($plays as $play)
		{
			if (isset($players[$play['player_id']]))
				$rows[] = $players[$play['player_id']] + ['plays' => $play['plays'], 'duration_s' => $play['duration_s'], 'percent' => 100 * $play['plays'] / $total];
		}
		usort($rows, static fn(array $a, array $b): int => [$b['plays'], $a['name']] <=> [$a['plays'], $b['name']]);

		return $rows;
	}
}
