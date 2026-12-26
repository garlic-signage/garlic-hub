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

namespace App\Modules\Player\Helper\Reports;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Modules\Player\Reports\ReportPeriod;
use DateTimeImmutable;
use Generator;

/**
 * The rows of the CSV files, the first one has the titles. Times are in the time zone of garlic-hub like on the page.
 */
readonly class CsvPreparer
{
	public function __construct(private Translator $translator) {}

	/**
	 * @param iterable<array{name: string, content_id: string, start_time: string, end_time: string, duration_s: int}> $plays
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function preparePlayed(iterable $plays, ReportPeriod $period): iterable
	{
		return $this->rows(
			[$this->translateMain('from'), $this->translateMain('until'), $this->translate('reports_duration') . ' (s)', $this->translate('reports_content'), $this->translate('reports_content_id')],
			$plays,
			fn(array $play): array => [$this->time($play['start_time'], $period), $this->time($play['end_time'], $period), $play['duration_s'], $play['name'], $play['content_id']]
		);
	}

	/**
	 * @param list<array{content_id: string, name: string, checksum: string, thumb_extension: string, item_thumbnail: string, plays: int, duration_s: int, percent: float}> $contents
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareStatistics(array $contents): iterable
	{
		return $this->rows(
			[$this->translate('reports_content'), $this->translate('reports_content_id'), $this->translate('reports_plays'), $this->translate('reports_duration') . ' (s)', '%'],
			$contents,
			// the comma belongs to the semicolon between the cells
			static fn(array $content): array => [$content['name'], $content['content_id'], $content['plays'], $content['duration_s'], number_format($content['percent'], 1, ',', '')]
		);
	}

	/**
	 * @param list<array{player_id: int, name: string, location: string, plays: int, duration_s: int, percent: float}> $players
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function preparePlayers(array $players): iterable
	{
		return $this->rows(
			[$this->translate('reports_players'), $this->translate('location'), $this->translate('reports_plays'), $this->translate('reports_duration') . ' (s)', '%'],
			$players,
			static fn(array $player): array => [$player['name'], $player['location'], $player['plays'], $player['duration_s'], number_format($player['percent'], 1, ',', '')]
		);
	}

	/**
	 * @param list<array{playlist_id: int, name: string, plays: int, duration_s: int, percent: float}> $playlists
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function preparePlaylists(array $playlists): iterable
	{
		$noPlaylist = $this->translate('reports_no_playlist');

		return $this->rows(
			[$this->translate('reports_playlists'), 'ID', $this->translate('reports_plays'), $this->translate('reports_duration') . ' (s)', '%'],
			$playlists,
			static fn(array $playlist): array => [$playlist['playlist_id'] === 0 ? $noPlaylist : $playlist['name'], $playlist['playlist_id'] ?: '', $playlist['plays'], $playlist['duration_s'], number_format($playlist['percent'], 1, ',', '')]
		);
	}

	/**
	 * @param iterable<array{event_time: string, event_type: string, event_source: string, event_name: string, metadata: array<string,string>}> $events
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareEvents(iterable $events, ReportPeriod $period): iterable
	{
		return $this->rows(
			[$this->translate('reports_time'), $this->translate('event_type'), $this->translate('event_source'), $this->translate('event_name'), $this->translate('event_details')],
			$events,
			function (array $event) use ($period): array
			{
				$details = [];
				foreach ($event['metadata'] as $name => $value)
					$details[] = $name . ': ' . $value;

				return [$this->time($event['event_time'], $period), $event['event_type'], $event['event_source'], $event['event_name'], implode(', ', $details)];
			}
		);
	}

	/**
	 * @param iterable<array{reported_at: string, system_start: string, time_zone: string, hdmi_output: string, disk_total: ?int, disk_free: ?int, cpu_usage: ?int, cpu_temperature: ?int, memory_total: ?int, memory_used: ?int}> $reports
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareSystem(iterable $reports, ReportPeriod $period): iterable
	{
		return $this->rows(
			[
				$this->translate('reports_time'), $this->translate('system_system_start'), $this->translate('system_time_zone'),
				$this->translate('system_cpu') . ' (%)', $this->translate('system_temperature') . ' (°C)',
				$this->translate('system_memory_total') . ' (B)', $this->translate('system_memory_used') . ' (B)',
				$this->translate('system_disk_total') . ' (B)', $this->translate('system_disk_free') . ' (B)', $this->translate('system_hdmi_output')
			],
			$reports,
			fn(array $report): array => [
				$this->time($report['reported_at'], $period), $this->time($report['system_start'], $period), $report['time_zone'],
				$report['cpu_usage'], $report['cpu_temperature'], $report['memory_total'], $report['memory_used'],
				$report['disk_total'], $report['disk_free'], $report['hdmi_output']
			]
		);
	}

	/**
	 * @param list<array{from: int, until: ?int, seconds: int}> $outages
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareConnection(array $outages, ReportPeriod $period): iterable
	{
		return $this->rows(
			[$this->translateMain('from'), $this->translateMain('until'), $this->translate('reports_duration') . ' (s)'],
			$outages,
			fn(array $outage): array => [$this->time('@' . $outage['from'], $period), $outage['until'] === null ? '' : $this->time('@' . $outage['until'], $period), $outage['seconds']]
		);
	}

	/**
	 * @param list<array{name: string, checksum: string, thumb_extension: string, state: string, file_size: int, transferred_size: int}> $files
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareInventory(array $files): iterable
	{
		$complete = $this->translate('inventory_complete');
		$transfer = $this->translate('inventory_transfer');

		return $this->rows(
			[$this->translate('inventory_file'), $this->translate('status'), $this->translate('inventory_size') . ' (B)', $this->translate('inventory_transferred') . ' (B)'],
			$files,
			static fn(array $file): array => [$file['name'], $file['state'] === 'complete' ? $complete : $transfer, $file['file_size'], $file['transferred_size']]
		);
	}

	/**
	 * @template T
	 * @param list<string> $titles
	 * @param iterable<T> $items
	 * @param callable(T): list<int|string|null> $toRow
	 * @return Generator<int,list<int|string|null>>
	 */
	private function rows(array $titles, iterable $items, callable $toRow): Generator
	{
		yield $titles;
		foreach ($items as $item)
			yield $toRow($item);
	}

	private function time(string $time, ReportPeriod $period): string
	{
		$timestamp = str_starts_with($time, '@') ? (int) substr($time, 1) : strtotime($time);

		return $timestamp === false ? $time : new DateTimeImmutable('@' . $timestamp)->setTimezone($period->from->getTimezone())->format('Y-m-d H:i:s');
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function translate(string $key): string
	{
		return $this->translator->translate($key, 'player');
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function translateMain(string $key): string
	{
		return $this->translator->translate($key, 'main');
	}
}
