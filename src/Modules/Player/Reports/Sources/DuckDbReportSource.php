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

use App\Framework\Database\DuckDb;
use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\ContentFilter;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Reports\ReportStore;
use App\Modules\Player\Reports\ReportType;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The reports garlic-hub took in itself.
 */
final readonly class DuckDbReportSource implements ReportSource
{
	use ReportRows;

	private const string ISO_FORMAT = "'%Y-%m-%dT%H:%M:%SZ'";

	private const string PLAY_COLUMNS   = 'content_id, strftime(start_time, ' . self::ISO_FORMAT . ') AS start_time, strftime(end_time, ' . self::ISO_FORMAT . ") AS end_time, greatest(date_diff('second', r.start_time, r.end_time), 0) AS duration_s";
	private const string PLAY_ORDER     = ' ORDER BY r.start_time DESC, content_id, r.end_time';
	private const string SUM_COLUMNS    = 'sum(r.plays)::BIGINT AS plays, sum(r.duration_s)::BIGINT AS duration_s';
	private const string EVENT_COLUMNS  = 'strftime(event_time, ' . self::ISO_FORMAT . ') AS event_time, event_type, event_source, event_name';
	private const string EVENT_ORDER    = ' ORDER BY r.event_time DESC, event_type, event_source, event_name';
	private const string SYSTEM_COLUMNS = 'strftime(reported_at, ' . self::ISO_FORMAT . ') AS reported_at, strftime(system_start, ' . self::ISO_FORMAT . ') AS system_start, * EXCLUDE (player_id, reported_at, system_start)';

	public function __construct(private DuckDb $duckDb, private ReportStore $store) {}

	public function findPlayLog(string $uuid, ReportPeriod $period, int $limit, int $offset): array
	{
		$count = $this->select(ReportType::PLAYLOG, $uuid, $period, 'count(*) AS total', '');
		$rows  = $this->select(
			ReportType::PLAYLOG, $uuid, $period,
			self::PLAY_COLUMNS,
			self::PLAY_ORDER . ' LIMIT ' . $limit . ' OFFSET ' . $offset
		);

		return ['total' => $this->number($count[0] ?? [], 'total') ?? 0, 'items' => array_map($this->toPlay(...), $rows)];
	}

	public function exportPlayLog(string $uuid, ReportPeriod $period): iterable
	{
		return $this->export(ReportType::PLAYLOG, $uuid, $period, self::PLAY_COLUMNS, self::PLAY_ORDER, $this->toPlay(...));
	}

	public function exportEvents(string $uuid, ReportPeriod $period, string $minType): iterable
	{
		return $this->export(ReportType::EVENT, $uuid, $period, self::EVENT_COLUMNS . ', to_json(metadata) AS metadata', $this->severityCondition($minType) . self::EVENT_ORDER, $this->toEvent(...));
	}

	public function exportSystemReports(string $uuid, ReportPeriod $period): iterable
	{
		return $this->export(ReportType::SYSTEM, $uuid, $period, self::SYSTEM_COLUMNS, ' ORDER BY r.reported_at DESC', $this->toSystemReport(...));
	}

	public function findPlays(string $uuid, ReportPeriod $period): array
	{
		$rows = $this->select(
			ReportType::PLAYLOG_HOURLY, $uuid, $period,
			'content_id, ' . self::SUM_COLUMNS,
			' GROUP BY content_id ORDER BY plays DESC, content_id LIMIT ' . self::MAX_CONTENTS
		);

		return array_map($this->toPlays(...), $rows);
	}

	public function findPlaysPerPeriod(string $uuid, ReportPeriod $period): array
	{
		return $this->toPlaysPerPeriod($this->select(ReportType::PLAYLOG_HOURLY, $uuid, $period, $this->periodColumns($period), ' GROUP BY period'));
	}

	public function findGroupPlays(array $uuids, ContentFilter $filter, ReportPeriod $period): array
	{
		$rows = $this->selectBetween(
			ReportType::PLAYLOG_HOURLY, $uuids, $period->from, $period->to,
			'content_id, ' . self::SUM_COLUMNS,
			$this->contentCondition($filter) . ' GROUP BY content_id ORDER BY plays DESC, content_id'
		);

		return array_map($this->toPlays(...), $rows);
	}

	public function findGroupPlaysPerPlayer(array $uuids, ContentFilter $filter, ReportPeriod $period): array
	{
		$rows = $this->selectBetween(
			ReportType::PLAYLOG_HOURLY, $uuids, $period->from, $period->to,
			'player_id, ' . self::SUM_COLUMNS,
			$this->contentCondition($filter) . ' GROUP BY player_id ORDER BY player_id'
		);

		return array_map($this->toPlayerPlays(...), $rows);
	}

	public function findGroupPlaysPerPeriod(array $uuids, ContentFilter $filter, ReportPeriod $period): array
	{
		return $this->toPlaysPerPeriod($this->selectBetween(ReportType::PLAYLOG_HOURLY, $uuids, $period->from, $period->to, $this->periodColumns($period), $this->contentCondition($filter) . ' GROUP BY period'));
	}

	private function contentCondition(ContentFilter $filter): string
	{
		if ($filter->checksum !== '')
			return ' AND ends_with(content_id, ' . DuckDb::quote($filter->checksum) . ')';

		return " AND regexp_extract(content_id, '^([0-9]+)-', 1) IN (" . implode(', ', array_map(static fn(int $playlistId): string => DuckDb::quote((string) $playlistId), $filter->playlistIds)) . ')';
	}

	private function periodColumns(ReportPeriod $period): string
	{
		$local = "hour AT TIME ZONE 'UTC' AT TIME ZONE " . DuckDb::quote($period->timeZone());
		$name  = match ($period->resolution())
		{
			'hour'  => "strftime(hour, '%Y-%m-%dT%H:00:00Z')",
			'day'   => 'strftime(' . $local . ", '%Y-%m-%d')",
			default => 'strftime(' . $local . ", '%Y-%m')"
		};

		return $name . ' AS period, sum(r.plays)::BIGINT AS plays';
	}

	public function findEvents(string $uuid, ReportPeriod $period, string $minType, int $limit, int $offset): array
	{
		$condition = $this->severityCondition($minType);

		$count = $this->select(ReportType::EVENT, $uuid, $period, 'count(*) AS total', $condition);
		$rows  = $this->select(
			ReportType::EVENT, $uuid, $period,
			self::EVENT_COLUMNS . ', metadata',
			$condition . self::EVENT_ORDER . ' LIMIT ' . $limit . ' OFFSET ' . $offset
		);

		return ['total' => $this->number($count[0] ?? [], 'total') ?? 0, 'items' => array_map($this->toEvent(...), $rows)];
	}

	public function findSystemReports(string $uuid, ReportPeriod $period): array
	{
		$rows = $this->select(
			ReportType::SYSTEM, $uuid, $period,
			self::SYSTEM_COLUMNS,
			' ORDER BY r.reported_at'
		);

		return array_map($this->toSystemReport(...), $rows);
	}

	public function findConnectGaps(string $uuid, ReportPeriod $period): ?array
	{
		// usually the player was there the day before, so the rest of the history is not read
		$start = $period->from->modify('-1 day');
		$rows  = $this->selectBetween(
			ReportType::CONNECT, [$uuid], $start, $period->to,
			'epoch(connected_at)::BIGINT AS connect, refresh, epoch(lead(connected_at) OVER times)::BIGINT AS next, lag(connected_at) OVER times IS NULL AS is_first',
			' WINDOW times AS (ORDER BY connected_at) QUALIFY next IS NULL OR is_first OR next - connect > greatest(2 * refresh, ' . self::MIN_GAP . ') ORDER BY connect'
		);
		if ($rows === [] || ($this->number($rows[0], 'connect') ?? 0) >= $period->from->getTimestamp())
		{
			$before = $this->selectBetween(ReportType::CONNECT, [$uuid], new DateTimeImmutable('@0'), $start, 'epoch(max(connected_at))::BIGINT AS connect, arg_max(refresh, connected_at) AS refresh', ' HAVING count(*) > 0');
			if ($before !== [])
				$rows = [$before[0] + ['next' => $rows[0]['connect'] ?? null], ...$rows];
		}
		if ($rows === [])
			return null;

		$gaps = [];
		foreach ($rows as $row)
		{
			$connect = $this->number($row, 'connect') ?? 0;
			$next    = $this->number($row, 'next');
			if ($next !== null && $this->isGap($connect, $this->number($row, 'refresh') ?? 0, $next))
				$gaps[] = ['from' => $connect, 'until' => $next];
		}
		$last = $rows[count($rows) - 1];

		return ['first' => $this->number($rows[0], 'connect') ?? 0, 'last' => $this->number($last, 'connect') ?? 0, 'last_refresh' => $this->number($last, 'refresh') ?? 0, 'gaps' => $gaps];
	}

	/**
	 * @return list<array<string,mixed>>
	 * @throws CoreException
	 */
	private function select(ReportType $type, string $uuid, ReportPeriod $period, string $columns, string $end): array
	{
		return $this->selectBetween($type, [$uuid], $period->from, $period->to, $columns, $end);
	}

	private function severityCondition(string $minType): string
	{
		$position = array_search($minType, self::EVENT_TYPES, true);

		return $position === false ? '' : ' AND event_type IN (' . implode(', ', array_map(DuckDb::quote(...), array_slice(self::EVENT_TYPES, $position))) . ')';
	}

	/**
	 * @template T
	 * @param callable(array<string,mixed>): T $toRow
	 * @return iterable<T>
	 * @throws CoreException
	 */
	private function export(ReportType $type, string $uuid, ReportPeriod $period, string $columns, string $end, callable $toRow): iterable
	{
		$file = $this->ask(function () use ($type, $uuid, $period, $columns, $end)
		{
			$sql = $this->sql($type, [$uuid], $period->from, $period->to, $columns, $end);

			return $sql === '' ? null : $this->duckDb->export($sql);
		});

		return $file === null ? [] : $this->readCsv($file, $toRow);
	}

	/**
	 * @param list<string> $uuids
	 * @return list<array<string,mixed>>
	 * @throws CoreException
	 */
	private function selectBetween(ReportType $type, array $uuids, DateTimeImmutable $from, DateTimeImmutable $to, string $columns, string $end): array
	{
		return $this->ask(function () use ($type, $uuids, $from, $to, $columns, $end): array
		{
			$sql = $this->sql($type, $uuids, $from, $to, $columns, $end);

			return $sql === '' ? [] : $this->duckDb->query($sql);
		});
	}

	/**
	 * A day is replaced at night by one file: a query which had the old names is asked again.
	 *
	 * @template T
	 * @param callable(): T $query
	 * @return T
	 * @throws CoreException
	 */
	private function ask(callable $query): mixed
	{
		try
		{
			return $query();
		}
		catch (CoreException)
		{
			return $query();
		}
	}

	/**
	 * @param list<string> $uuids
	 * @return string empty without any file
	 */
	private function sql(ReportType $type, array $uuids, DateTimeImmutable $from, DateTimeImmutable $to, string $columns, string $end): string
	{
		$utc   = new DateTimeZone('UTC');
		$from  = $from->setTimezone($utc);
		// a report can not arrive before its time, but the clock of the player may be a bit ahead
		$files = $this->store->findFiles($type, $from->modify('-1 day')->format('Y-m-d'));
		if ($files === [])
			return '';

		return 'SELECT ' . $columns . ' FROM read_parquet([' . implode(', ', array_map(DuckDb::quote(...), $files)) . ']) AS r'
			. ' WHERE player_id IN (' . implode(', ', array_map(DuckDb::quote(...), $uuids)) . ')'
			. ' AND r.' . $type->timeColumn() . ' >= TIMESTAMP ' . DuckDb::quote($from->format('Y-m-d H:i:s'))
			. ' AND r.' . $type->timeColumn() . ' < TIMESTAMP ' . DuckDb::quote($to->setTimezone($utc)->format('Y-m-d H:i:s'))
			. $end;
	}
}
