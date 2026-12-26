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

use Generator;

/**
 * Brings the rows of both sources to the same shape.
 */
trait ReportRows
{
	/**
	 * @param array<string,mixed> $row
	 * @return array{content_id: string, start_time: string, end_time: string, duration_s: int}
	 */
	private function toPlay(array $row): array
	{
		return ['content_id' => $this->text($row, 'content_id'), 'start_time' => $this->text($row, 'start_time'), 'end_time' => $this->text($row, 'end_time'), 'duration_s' => $this->number($row, 'duration_s') ?? 0];
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array{content_id: string, plays: int, duration_s: int}
	 */
	private function toPlays(array $row): array
	{
		return ['content_id' => $this->text($row, 'content_id'), 'plays' => $this->number($row, 'plays') ?? 0, 'duration_s' => $this->number($row, 'duration_s') ?? 0];
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array{player_id: string, plays: int, duration_s: int}
	 */
	private function toPlayerPlays(array $row): array
	{
		return ['player_id' => $this->text($row, 'player_id'), 'plays' => $this->number($row, 'plays') ?? 0, 'duration_s' => $this->number($row, 'duration_s') ?? 0];
	}

	/**
	 * @param list<array<string,mixed>> $rows
	 * @return array<string,int> period => plays
	 */
	private function toPlaysPerPeriod(array $rows): array
	{
		$plays = [];
		foreach ($rows as $row)
			$plays[$this->text($row, 'period')] = $this->number($row, 'plays') ?? 0;

		return $plays;
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array{event_time: string, event_type: string, event_source: string, event_name: string, metadata: array<string,string>}
	 */
	private function toEvent(array $row): array
	{
		$metadata = [];
		foreach (is_array($row['metadata'] ?? null) ? $row['metadata'] : [] as $name => $value)
			$metadata[(string) $name] = is_scalar($value) ? (string) $value : '';

		return [
			'event_time'   => $this->text($row, 'event_time'),
			'event_type'   => $this->text($row, 'event_type'),
			'event_source' => $this->text($row, 'event_source'),
			'event_name'   => $this->text($row, 'event_name'),
			'metadata'     => $metadata
		];
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array{reported_at: string, system_start: string, time_zone: string, hdmi_output: string, disk_total: ?int, disk_free: ?int, cpu_usage: ?int, cpu_temperature: ?int, memory_total: ?int, memory_used: ?int}
	 */
	private function toSystemReport(array $row): array
	{
		return [
			'reported_at'     => $this->text($row, 'reported_at'),
			'system_start'    => $this->text($row, 'system_start'),
			'time_zone'       => $this->text($row, 'time_zone'),
			'hdmi_output'     => $this->text($row, 'hdmi_output'),
			'disk_total'      => $this->number($row, 'disk_total'),
			'disk_free'       => $this->number($row, 'disk_free'),
			'cpu_usage'       => $this->number($row, 'cpu_usage'),
			'cpu_temperature' => $this->number($row, 'cpu_temperature'),
			'memory_total'    => $this->number($row, 'memory_total'),
			'memory_used'     => $this->number($row, 'memory_used')
		];
	}

	/**
	 * @template T
	 * @param resource $file CSV with the names of the columns in the first line
	 * @param callable(array<string,mixed>): T $toRow
	 * @return Generator<int,T>
	 */
	private function readCsv($file, callable $toRow): Generator
	{
		$names = fgetcsv($file, escape: '') ?: [];
		while (is_array($values = fgetcsv($file, escape: '')))
		{
			if (count($values) !== count($names))
				continue;

			$row = [];
			foreach ($names as $index => $name)
				$row[(string) $name] = $values[$index];
			// a JSON object in the only column which is no text or number
			if (is_string($row['metadata'] ?? null))
				$row['metadata'] = json_decode($row['metadata'], true);

			yield $toRow($row);
		}
		fclose($file);
	}

	private function isGap(int $connect, int $refresh, int $next): bool
	{
		return $next - $connect > max(2 * $refresh, ReportSource::MIN_GAP);
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function text(array $row, string $name): string
	{
		$value = $row[$name] ?? '';

		return is_scalar($value) ? (string) $value : '';
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function number(array $row, string $name): ?int
	{
		return is_numeric($row[$name] ?? null) ? (int) $row[$name] : null;
	}
}
