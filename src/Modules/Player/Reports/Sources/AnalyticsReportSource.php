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

namespace App\Modules\Player\Reports\Sources;

use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\AnalyticsClient;
use App\Modules\Player\Reports\ContentFilter;
use App\Modules\Player\Reports\ReportPeriod;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * The reports of an external garlic-analytics, read over its API.
 */
final readonly class AnalyticsReportSource implements ReportSource
{
	use ReportRows;

	private const int PAGE_SIZE = 1000;
	private const int MAX_PAGES = 10;

	public function __construct(private AnalyticsClient $client) {}

	public function findPlayLog(string $uuid, ReportPeriod $period, int $limit, int $offset): array
	{
		$page = $this->request('/v1/playlog', $uuid, $period, ['order' => 'desc', 'limit' => $limit, 'offset' => $offset]);

		return ['total' => $page['total'], 'items' => array_map($this->toPlay(...), $page['items'])];
	}

	public function exportPlayLog(string $uuid, ReportPeriod $period): iterable
	{
		return $this->readCsv($this->download('/v1/playlog/export', $uuid, $period), $this->toPlay(...));
	}

	public function exportEvents(string $uuid, ReportPeriod $period, string $minType): iterable
	{
		return $this->readCsv($this->download('/v1/eventlog/export', $uuid, $period, $minType === '' ? [] : ['min_type' => $minType]), $this->toEvent(...));
	}

	public function exportSystemReports(string $uuid, ReportPeriod $period): iterable
	{
		return $this->readCsv($this->download('/v1/systemlog/export', $uuid, $period), $this->toSystemReport(...));
	}

	public function findPlays(string $uuid, ReportPeriod $period): array
	{
		$page = $this->request('/v1/playlog/stats', $uuid, $period, ['sort' => 'plays', 'order' => 'desc', 'limit' => self::MAX_CONTENTS]);

		return array_map($this->toPlays(...), $page['items']);
	}

	public function findPlaysPerPeriod(string $uuid, ReportPeriod $period): array
	{
		$page = $this->request('/v1/playlog/stats/period', $uuid, $period, ['resolution' => $period->resolution(), 'time_zone' => $period->timeZone(), 'order' => 'asc', 'limit' => self::PAGE_SIZE]);

		return $this->toPlaysPerPeriod($page['items']);
	}

	public function findGroupPlays(array $uuids, ContentFilter $filter, ReportPeriod $period): array
	{
		return array_map($this->toPlays(...), $this->queryGroup('/v1/playlog/stats/group', $uuids, $filter, $period, ['sort' => 'plays', 'order' => 'desc']));
	}

	public function findGroupPlaysPerPlayer(array $uuids, ContentFilter $filter, ReportPeriod $period): array
	{
		return array_map($this->toPlayerPlays(...), $this->queryGroup('/v1/playlog/stats/group/player', $uuids, $filter, $period, []));
	}

	public function findGroupPlaysPerPeriod(array $uuids, ContentFilter $filter, ReportPeriod $period): array
	{
		return $this->toPlaysPerPeriod($this->queryGroup('/v1/playlog/stats/group/period', $uuids, $filter, $period, ['resolution' => $period->resolution(), 'time_zone' => $period->timeZone(), 'order' => 'asc']));
	}

	/**
	 * @param list<string> $uuids
	 * @param array<string,string> $parameters
	 * @return list<array<string,mixed>>
	 * @throws CoreException
	 */
	private function queryGroup(string $path, array $uuids, ContentFilter $filter, ReportPeriod $period, array $parameters): array
	{
		$parameters += [
			'player_ids' => $uuids,
			'from'       => $period->from->format(DateTimeInterface::ATOM),
			'to'         => $period->to->format(DateTimeInterface::ATOM),
			'limit'      => self::PAGE_SIZE
		];

		if ($filter->checksum !== '')
			$parameters['content_suffix'] = $filter->checksum;
		else
			$parameters['content_prefixes'] = array_map(static fn(int $playlistId): string => $playlistId . '-', $filter->playlistIds);

		$rows = [];
		for ($number = 0; $number < self::MAX_PAGES; $number++)
		{
			$page = $this->client->query($path, $parameters + ['offset' => $number * self::PAGE_SIZE]);
			array_push($rows, ...$page['items']);
			if (count($rows) >= $page['total'] || $page['items'] === [])
				break;
		}

		return $rows;
	}

	public function findEvents(string $uuid, ReportPeriod $period, string $minType, int $limit, int $offset): array
	{
		$page = $this->request('/v1/eventlog', $uuid, $period, ['order' => 'desc', 'limit' => $limit, 'offset' => $offset] + ($minType === '' ? [] : ['min_type' => $minType]));

		return ['total' => $page['total'], 'items' => array_map($this->toEvent(...), $page['items'])];
	}

	public function findSystemReports(string $uuid, ReportPeriod $period): array
	{
		$reports = [];
		for ($number = 0; $number < self::MAX_PAGES; $number++)
		{
			$page = $this->request('/v1/systemlog', $uuid, $period, ['order' => 'asc', 'limit' => self::PAGE_SIZE, 'offset' => $number * self::PAGE_SIZE]);
			array_push($reports, ...array_map($this->toSystemReport(...), $page['items']));
			if (count($reports) >= $page['total'] || $page['items'] === [])
				break;
		}

		return $reports;
	}

	/**
	 * The single connects can only be asked for a day, a player with a refresh of a minute has 130000 in three months.
	 * So the sums per hour tell first in which hours a connect is missing.
	 */
	public function findConnectGaps(string $uuid, ReportPeriod $period): ?array
	{
		$hours = $this->findConnectHours($uuid, $period);
		if ($hours === [])
			return null;

		$connects = $this->findConnects($uuid, $hours, $period->to->getTimestamp());
		if ($connects === [])
			return null;

		$gaps = [];
		foreach ($connects as $index => $connect)
		{
			$next = $connects[$index + 1] ?? null;
			if ($next !== null && $this->isGap($connect['time'], $connect['refresh'], $next['time']) && !$this->hasCompleteHour($hours, $connect['time'], $next['time']))
				$gaps[] = ['from' => $connect['time'], 'until' => $next['time']];
		}
		$last = $connects[count($connects) - 1];

		return ['first' => $connects[0]['time'], 'last' => $last['time'], 'last_refresh' => $last['refresh'], 'gaps' => $gaps];
	}

	/**
	 * @return array<int,bool> start of the hour => true when no connect is missing in it and beside it
	 * @throws CoreException
	 */
	private function findConnectHours(string $uuid, ReportPeriod $period): array
	{
		$start    = $period->from->modify('-1 day');
		$complete = [];
		for ($number = 0; $number < self::MAX_PAGES; $number++)
		{
			$page = $this->requestBetween('/v1/connectlog', $uuid, $start, $period->to, ['resolution' => 'hour', 'order' => 'asc', 'limit' => self::PAGE_SIZE, 'offset' => $number * self::PAGE_SIZE]);
			foreach ($page['items'] as $row)
			{
				$covered = $this->number($row, 'covered_s') ?? 0;
				$refresh = intdiv($covered, max(1, $this->number($row, 'connects') ?? 1));
				$complete[(int) strtotime($this->text($row, 'period'))] = $covered > 3600 - max($refresh, 120);
			}
			if (count($complete) >= $page['total'] || $page['items'] === [])
				break;
		}

		if ($complete === [] || array_key_first($complete) >= $period->from->getTimestamp())
		{
			$before = $this->requestBetween('/v1/connectlog', $uuid, new DateTimeImmutable('2020-01-01T00:00:00Z'), $start, ['resolution' => 'hour', 'order' => 'desc', 'limit' => 1]);
			if ($before['items'] !== [])
				$complete = [(int) strtotime($this->text($before['items'][0], 'period')) => false] + $complete;
		}

		$hours = [];
		foreach ($complete as $hour => $isComplete)
			$hours[$hour] = $isComplete && ($complete[$hour - 3600] ?? false) && ($complete[$hour + 3600] ?? false);

		return $hours;
	}

	/**
	 * The connects of the hours which are not complete.
	 *
	 * @param array<int,bool> $hours
	 * @return list<array{time: int, refresh: int}>
	 * @throws CoreException
	 */
	private function findConnects(string $uuid, array $hours, int $end): array
	{
		$ranges = [];
		$start  = 0;
		foreach (array_keys($hours, false, true) as $hour)
		{
			// a request is for a day at most
			if (($ranges[$start] ?? 0) !== $hour || $hour - $start >= 86400)
				$start = $hour;
			$ranges[$start] = $hour + 3600;
		}

		$connects = [];
		foreach ($ranges as $from => $to)
		{
			$offset = 0;
			do
			{
				$page = $this->requestBetween('/v1/connectlog/raw', $uuid, new DateTimeImmutable('@' . $from), new DateTimeImmutable('@' . min($to, $end)), ['order' => 'asc', 'limit' => self::PAGE_SIZE, 'offset' => $offset]);
				foreach ($page['items'] as $row)
					$connects[] = ['time' => (int) strtotime($this->text($row, 'connected_at')), 'refresh' => $this->number($row, 'refresh') ?? 0];
				$offset += self::PAGE_SIZE;
			}
			while ($offset < $page['total'] && $page['items'] !== []);
		}

		return $connects;
	}

	/**
	 * @param array<int,bool> $hours
	 */
	private function hasCompleteHour(array $hours, int $from, int $until): bool
	{
		for ($hour = $from - $from % 3600 + 3600; $hour < $until; $hour += 3600)
		{
			if ($hours[$hour] ?? false)
				return true;
		}

		return false;
	}

	/**
	 * @param array<string,string> $parameters
	 * @return resource
	 * @throws CoreException
	 */
	private function download(string $path, string $uuid, ReportPeriod $period, array $parameters = [])
	{
		return $this->client->download($path, $parameters + ['player_id' => $uuid, 'from' => $period->from->format(DateTimeInterface::ATOM), 'to' => $period->to->format(DateTimeInterface::ATOM), 'order' => 'desc']);
	}

	/**
	 * @param array<string,int|string> $parameters
	 * @return array{total: int, items: list<array<string,mixed>>}
	 * @throws CoreException
	 */
	private function request(string $path, string $uuid, ReportPeriod $period, array $parameters): array
	{
		return $this->requestBetween($path, $uuid, $period->from, $period->to, $parameters);
	}

	/**
	 * @param array<string,int|string> $parameters
	 * @return array{total: int, items: list<array<string,mixed>>}
	 * @throws CoreException
	 */
	private function requestBetween(string $path, string $uuid, DateTimeImmutable $from, DateTimeImmutable $to, array $parameters): array
	{
		return $this->client->fetch($path, $parameters + ['player_id' => $uuid, 'from' => $from->format(DateTimeInterface::ATOM), 'to' => $to->format(DateTimeInterface::ATOM)]);
	}
}
