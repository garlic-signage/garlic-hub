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

namespace App\Modules\Player\Reports;

/**
 * The files the players put to garlic-hub, the value is the start of the file name, and the connects. All but the inventory have a
 * history in Parquet files. The columns of playlog, event and system are the ones of garlic-analytics.
 */
enum ReportType: string
{
	case PLAYLOG   = 'playlog';
	case EVENT     = 'event';
	case SYSTEM    = 'system';
	case EXECUTION = 'task_execution';
	case INVENTORY = 'inventory';
	/** no file of the player: the plays of the play log per player, content and hour, the statistics read only these */
	case PLAYLOG_HOURLY = 'playlog_hourly';
	/** no file of the player: garlic-hub notes it itself, see ConnectLog */
	case CONNECT   = 'connect';

	public static function fromFileName(string $fileName): ?self
	{
		$type = preg_match('/^([a-z_]+)-[A-Za-z0-9_.-]+\.xml$/D', $fileName, $matches) === 1 ? self::tryFrom($matches[1]) : null;

		return $type === self::CONNECT || $type === self::PLAYLOG_HOURLY ? null : $type;
	}

	/**
	 * The hours come before the play log: its merged file has another name and would be counted again.
	 *
	 * @return list<self>
	 */
	public static function withHistory(): array
	{
		return [self::PLAYLOG_HOURLY, self::PLAYLOG, self::EVENT, self::SYSTEM, self::EXECUTION, self::CONNECT];
	}

	/**
	 * The latest file of the player is kept: it has more than the history.
	 */
	public function isKept(): bool
	{
		return $this === self::SYSTEM || $this === self::EXECUTION;
	}

	/**
	 * The element around the entries: without it the file is another report.
	 */
	public function logElement(): string
	{
		return match ($this)
		{
			self::PLAYLOG   => 'contentPlayLog',
			self::EVENT     => 'playerEventLog',
			self::SYSTEM    => 'player',
			self::EXECUTION => 'taskState',
			self::INVENTORY => 'contentDirectory',
			self::PLAYLOG_HOURLY, self::CONNECT => ''
		};
	}

	public function itemElement(): string
	{
		return match ($this)
		{
			self::PLAYLOG   => 'contentPlayed',
			self::EVENT     => 'event',
			self::SYSTEM    => 'systemInfo',
			self::EXECUTION => 'task',
			self::INVENTORY => 'object',
			self::PLAYLOG_HOURLY, self::CONNECT => ''
		};
	}

	/**
	 * The columns of the Parquet files with their types in DuckDB, all times are UTC.
	 *
	 * @return array<string,string>
	 */
	public function columns(): array
	{
		return match ($this)
		{
			self::PLAYLOG   => ['player_id' => 'VARCHAR', 'content_id' => 'VARCHAR', 'start_time' => 'TIMESTAMP', 'end_time' => 'TIMESTAMP'],
			self::PLAYLOG_HOURLY => ['player_id' => 'VARCHAR', 'content_id' => 'VARCHAR', 'hour' => 'TIMESTAMP', 'plays' => 'BIGINT', 'duration_s' => 'BIGINT'],
			self::EVENT     => ['player_id' => 'VARCHAR', 'event_time' => 'TIMESTAMP', 'event_type' => 'VARCHAR', 'event_source' => 'VARCHAR', 'event_name' => 'VARCHAR', 'metadata' => 'MAP(VARCHAR, VARCHAR)'],
			self::SYSTEM    => [
				'player_id' => 'VARCHAR', 'reported_at' => 'TIMESTAMP', 'system_start' => 'TIMESTAMP', 'time_zone' => 'VARCHAR',
				'disk_total' => 'UBIGINT', 'disk_free' => 'UBIGINT', 'cpu_usage' => 'INTEGER', 'cpu_temperature' => 'INTEGER',
				'memory_total' => 'UBIGINT', 'memory_used' => 'UBIGINT', 'hdmi_output' => 'VARCHAR'
			],
			self::EXECUTION => ['player_id' => 'VARCHAR', 'task_id' => 'VARCHAR', 'updated_at' => 'TIMESTAMP', 'state' => 'VARCHAR'],
			self::INVENTORY => [],
			self::CONNECT   => ['player_id' => 'VARCHAR', 'connected_at' => 'TIMESTAMP', 'refresh' => 'UINTEGER']
		};
	}

	/**
	 * The queries ask for one player and a time.
	 */
	public function timeColumn(): string
	{
		return match ($this)
		{
			self::PLAYLOG   => 'start_time',
			self::PLAYLOG_HOURLY => 'hour',
			self::EVENT     => 'event_time',
			self::SYSTEM    => 'reported_at',
			self::EXECUTION => 'updated_at',
			self::INVENTORY => '',
			self::CONNECT   => 'connected_at'
		};
	}
}
