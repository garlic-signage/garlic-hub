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
use App\Modules\Player\Reports\ContentFilter;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Reports\Sources\ReportSource;

/**
 * The plays of any number of players: the source is asked in parts.
 */
readonly class GroupPlays
{
	public function __construct(private ReportSource $source) {}

	/**
	 * @param list<string> $uuids
	 * @return list<array{content_id: string, plays: int, duration_s: int}> a content can be there several times
	 * @throws CoreException
	 */
	public function find(array $uuids, ContentFilter $filter, ReportPeriod $period): array
	{
		$plays = [];
		foreach (array_chunk($uuids, ReportSource::MAX_PLAYERS) as $chunk)
			array_push($plays, ...$this->source->findGroupPlays($chunk, $filter, $period));

		return $plays;
	}

	/**
	 * @param list<string> $uuids
	 * @return array<string,int> period => plays
	 * @throws CoreException
	 */
	public function countPerPeriod(array $uuids, ContentFilter $filter, ReportPeriod $period): array
	{
		$counts = [];
		foreach (array_chunk($uuids, ReportSource::MAX_PLAYERS) as $chunk)
		{
			foreach ($this->source->findGroupPlaysPerPeriod($chunk, $filter, $period) as $name => $count)
				$counts[$name] = ($counts[$name] ?? 0) + $count;
		}

		return $counts;
	}

	/**
	 * @param array<string,array{player_id: int, name: string, location: string}> $players UUID => player
	 * @return list<array{player_id: int, name: string, location: string, plays: int, duration_s: int, percent: float}> the ones with a play, the most plays first
	 * @throws CoreException
	 */
	public function findPlayers(array $players, ContentFilter $filter, ReportPeriod $period): array
	{
		$plays = [];
		foreach (array_chunk(array_map(strval(...), array_keys($players)), ReportSource::MAX_PLAYERS) as $chunk)
			array_push($plays, ...$this->source->findGroupPlaysPerPlayer($chunk, $filter, $period));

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
