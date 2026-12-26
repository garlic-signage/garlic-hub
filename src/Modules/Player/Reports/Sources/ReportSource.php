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
use App\Modules\Player\Reports\ReportPeriod;

/**
 * Where the pages with the reports get their data: garlic-hub itself or garlic-analytics. The queries and the names of
 * the fields are the ones of the API of garlic-analytics, all times are UTC (2026-12-24T10:00:00Z).
 */
interface ReportSource
{
	/** the severities of the events, the lowest first */
	public const array EVENT_TYPES = ['debug', 'informational', 'notice', 'warning', 'error', 'critical', 'fatal'];

	/** a player which is away for a shorter time (in seconds) or for one refresh is not missed */
	public const int MIN_GAP = 300;

	/** the most players of a query for playlists */
	public const int MAX_PLAYERS = 1000;

	/** the most contents of findPlays() */
	public const int MAX_CONTENTS = 1000;

	/**
	 * The single plays, the newest first.
	 *
	 * @return array{total: int, items: list<array{content_id: string, start_time: string, end_time: string, duration_s: int}>}
	 * @throws CoreException
	 */
	public function findPlayLog(string $uuid, ReportPeriod $period, int $limit, int $offset): array;

	/**
	 * All plays, the newest first. The rows of the exports are read one by one, whether the source answers is known
	 * before the first one.
	 *
	 * @return iterable<array{content_id: string, start_time: string, end_time: string, duration_s: int}>
	 * @throws CoreException
	 */
	public function exportPlayLog(string $uuid, ReportPeriod $period): iterable;

	/**
	 * How often and how long the player played a content, the most played first.
	 *
	 * @return list<array{content_id: string, plays: int, duration_s: int}>
	 * @throws CoreException
	 */
	public function findPlays(string $uuid, ReportPeriod $period): array;

	/**
	 * The plays per hour, day or month. The ones without a play are missing.
	 *
	 * @return array<string,int> period => plays
	 * @throws CoreException
	 */
	public function findPlaysPerPeriod(string $uuid, ReportPeriod $period): array;

	/**
	 * How often and how long the players together played the contents of the playlists, see ContentId.
	 *
	 * @param non-empty-list<string> $uuids at most MAX_PLAYERS
	 * @param non-empty-list<int> $playlistIds
	 * @return list<array{content_id: string, plays: int, duration_s: int}>
	 * @throws CoreException
	 */
	public function findPlaylistPlays(array $uuids, array $playlistIds, ReportPeriod $period): array;

	/**
	 * The same per player, the ones without a play are missing.
	 *
	 * @param non-empty-list<string> $uuids at most MAX_PLAYERS
	 * @param non-empty-list<int> $playlistIds
	 * @return list<array{player_id: string, plays: int, duration_s: int}>
	 * @throws CoreException
	 */
	public function findPlaylistPlaysPerPlayer(array $uuids, array $playlistIds, ReportPeriod $period): array;

	/**
	 * The same per hour, day or month like findPlaysPerPeriod().
	 *
	 * @param non-empty-list<string> $uuids at most MAX_PLAYERS
	 * @param non-empty-list<int> $playlistIds
	 * @return array<string,int> period => plays
	 * @throws CoreException
	 */
	public function findPlaylistPlaysPerPeriod(array $uuids, array $playlistIds, ReportPeriod $period): array;

	/**
	 * The newest first.
	 *
	 * @param string $minType one of EVENT_TYPES, empty for all
	 * @return array{total: int, items: list<array{event_time: string, event_type: string, event_source: string, event_name: string, metadata: array<string,string>}>}
	 * @throws CoreException
	 */
	public function findEvents(string $uuid, ReportPeriod $period, string $minType, int $limit, int $offset): array;

	/**
	 * All events, the newest first.
	 *
	 * @param string $minType one of EVENT_TYPES, empty for all
	 * @return iterable<array{event_time: string, event_type: string, event_source: string, event_name: string, metadata: array<string,string>}>
	 * @throws CoreException
	 */
	public function exportEvents(string $uuid, ReportPeriod $period, string $minType): iterable;

	/**
	 * All system reports, the newest first.
	 *
	 * @return iterable<array{reported_at: string, system_start: string, time_zone: string, hdmi_output: string, disk_total: ?int, disk_free: ?int, cpu_usage: ?int, cpu_temperature: ?int, memory_total: ?int, memory_used: ?int}>
	 * @throws CoreException
	 */
	public function exportSystemReports(string $uuid, ReportPeriod $period): iterable;

	/**
	 * The oldest first. What the player does not tell is null.
	 *
	 * @return list<array{reported_at: string, system_start: string, time_zone: string, hdmi_output: string, disk_total: ?int, disk_free: ?int, cpu_usage: ?int, cpu_temperature: ?int, memory_total: ?int, memory_used: ?int}>
	 * @throws CoreException
	 */
	public function findSystemReports(string $uuid, ReportPeriod $period): array;

	/**
	 * When the player was not heard of, all times are timestamps. The first connect can be before the period: then
	 * the player was already there, and a gap can start before the period, too.
	 *
	 * @return array{first: int, last: int, last_refresh: int, gaps: list<array{from: int, until: int}>}|null null without any connect until the end of the period
	 * @throws CoreException
	 */
	public function findConnectGaps(string $uuid, ReportPeriod $period): ?array;
}
