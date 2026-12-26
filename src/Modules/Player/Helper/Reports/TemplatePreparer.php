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
use App\Framework\Media\MediaUrlSigner;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Services\PlayerReportService;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * The pages with the reports of a player, a playlist and a medium. Only the open tab has data, the tabs are links.
 */
readonly class TemplatePreparer
{
	/** the severities to choose from: the event log shows them and the worse ones */
	public const array MIN_TYPES = ['informational', 'warning', 'error', 'critical'];

	/** the slices of the pie, the last one is the rest */
	private const int MAX_SLICES = 9;

	/** property of the player => translation. The others are shown with the name the player gives them */
	private const array DEVICE_NAMES = [
		'manufacturer'                         => 'device_manufacturer',
		'modelName'                            => 'model',
		'garlic.player.version'                => 'device_version',
		'garlic.uptime.player'                 => 'device_uptime_player',
		'garlic.uptime.system'                 => 'device_uptime_system',
		'garlic.memory.player'                 => 'device_memory',
		'garlic.memory.player.max'             => 'device_memory_max',
		'garlic.threads'                       => 'device_threads',
		'garlic.threads.max'                   => 'device_threads_max',
		'garlic.throttling'                    => 'device_throttling',
		'info.playerName'                      => 'player_name',
		'content.serverUrl'                    => 'content_url',
		'hardware.videoOut.0.rotation'         => 'rotation',
		'hardware.audioOut.0.masterSoundLevel' => 'device_volume',
		'display.brightness'                   => 'device_brightness',
		'schedule.reboot.days'                 => 'reboot_days',
		'schedule.reboot.time'                 => 'reboot_time',
		'time.timeZone'                        => 'system_time_zone',
		'system.locale'                        => 'device_locale'
	];

	public function __construct(private Translator $translator, private MediaUrlSigner $mediaUrlSigner) {}

	/**
	 * @param array<string,mixed> $player
	 * @param list<string> $tabs
	 * @param array<string,mixed> $content the sections of the open tab
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepare(array $player, array $tabs, string $openTab, ReportPeriod $period, string $minType, array $content): array
	{
		$select = [];
		if ($openTab === 'events')
		{
			$options = [];
			foreach (self::MIN_TYPES as $type)
				$options[] = ['OPTION' => $type, 'LANG_OPTION' => $this->translate('event_' . $type), 'SELECTED' => $type === $minType ? 'selected' : ''];
			$select[] = ['NAME' => 'min_type', 'LANG_SELECT' => $this->translate('event_min_type'), 'LANG_ALL' => $this->translate('event_all'), 'option' => $options];
		}

		return $this->preparePage('/player/reports/' . (int) $player['player_id'], (string) $player['player_name'], $tabs, $openTab, $period, $select, $content);
	}

	/**
	 * @param array<string,mixed> $playlist
	 * @param list<string> $tabs
	 * @param list<array{player_id: int, name: string, ...}> $players to choose from
	 * @param array<string,mixed> $content the sections of the open tab
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function preparePlaylist(array $playlist, array $tabs, string $openTab, ReportPeriod $period, array $players, int $playerId, array $content): array
	{
		$select = [];
		if ($players !== [])
		{
			$options = [];
			foreach ($players as $player)
				$options[] = ['OPTION' => $player['player_id'], 'LANG_OPTION' => $player['name'], 'SELECTED' => $player['player_id'] === $playerId ? 'selected' : ''];
			$select[] = ['NAME' => 'player_id', 'LANG_SELECT' => $this->translate('reports_players'), 'LANG_ALL' => $this->translate('event_all'), 'option' => $options];
		}

		return $this->preparePage('/playlists/reports/' . (int) $playlist['playlist_id'], (string) $playlist['playlist_name'], $tabs, $openTab, $period, $select, $content);
	}

	/**
	 * @param array<string,mixed> $medium
	 * @param list<string> $tabs
	 * @param array<string,mixed> $content the sections of the open tab
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareMedium(array $medium, array $tabs, string $openTab, ReportPeriod $period, array $content): array
	{
		return $this->preparePage('/mediapool/reports/' . $medium['media_id'], (string) $medium['filename'], $tabs, $openTab, $period, [], $content);
	}

	/**
	 * @param list<string> $tabs
	 * @param list<array<string,mixed>> $select
	 * @param array<string,mixed> $content
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function preparePage(string $page, string $name, array $tabs, string $openTab, ReportPeriod $period, array $select, array $content): array
	{
		$title = $this->translate('device_management_reports') . ': ' . $name;
		$days  = ['from' => $period->firstDay(), 'until' => $period->lastDay()];

		return [
			'main_layout' => [
				'LANG_PAGE_TITLE' => $title,
				'additional_css'  => ['/css/player/reports.css'],
				'footer_modules'  => ['/js/player/reports/init.js'],
				'footer_scripts'  => ['/js/external/chart.umd.min.js']
			],
			'this_layout' => [
				'template' => 'player/reports',
				'data'     => $content + [
					'LANG_PAGE_HEADER' => $title,
					'tabs'             => array_map(fn(string $tab): array => [
						'LINK'        => $page . '?' . http_build_query(['tab' => $tab] + $days),
						'MODULE'      => $tab,
						'LANG_MODULE' => $this->translate('reports_' . $tab),
						'ACTIVE'      => $tab === $openTab ? 'active' : ''
					], $tabs),
					'PAGE'             => $page,
					'TAB'              => $openTab,
					// the inventory is the one of now
					'filter' => $openTab === 'inventory' ? [] : [[
						'FROM'        => $days['from'],
						'UNTIL'       => $days['until'],
						'LANG_FROM'   => $this->translator->translate('from', 'main'),
						'LANG_UNTIL'  => $this->translator->translate('until', 'main'),
						'LANG_FILTER' => $this->translator->translate('filter', 'main'),
						'select'      => $select
					]]
				]
			]
		];
	}

	/**
	 * @param array{total: int, items: list<array{name: string, checksum: string, thumb_extension: string, item_thumbnail: string, start_time: string, end_time: string, duration_s: int}>} $plays
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function preparePlayed(int $playerId, array $plays, ReportPeriod $period, int $page): array
	{
		if ($plays['items'] === [])
			return $this->prepareEmpty();

		$rows = [];
		foreach ($plays['items'] as $play)
			$rows[] = $this->prepareThumbnail($play) + ['NAME' => $play['name'], 'START' => $this->formatTime($play['start_time'], $period, 'Y-m-d H:i:s'), 'END' => $this->formatTime($play['end_time'], $period, 'Y-m-d H:i:s'), 'DURATION' => $this->formatDuration($play['duration_s'])];

		return [
			'played' => [[
				'LANG_START'    => $this->translator->translate('from', 'main'),
				'LANG_END'      => $this->translator->translate('until', 'main'),
				'LANG_CONTENT'  => $this->translate('reports_content'),
				'LANG_DURATION' => $this->translate('reports_duration'),
				'row'           => $rows
			]],
			'pager' => $this->preparePager($playerId, ['tab' => 'played'], $period, $plays['total'], $page)
		];
	}

	/**
	 * @param array{contents: list<array{content_id: string, name: string, checksum: string, thumb_extension: string, item_thumbnail: string, plays: int, duration_s: int, percent: float}>, periods: array<string,int>} $statistics
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareStatistics(array $statistics): array
	{
		if ($statistics['contents'] === [])
			return $this->prepareEmpty();

		$rows = [];
		foreach ($statistics['contents'] as $content)
			$rows[] = $this->prepareThumbnail($content) + ['NAME' => $content['name'], 'PLAYS' => $content['plays'], 'DURATION' => $this->formatDuration($content['duration_s']), 'PERCENT' => number_format($content['percent'], 1)];

		$slices = $statistics['contents'];
		$others = count($slices) > self::MAX_SLICES ? array_splice($slices, self::MAX_SLICES - 1) : [];
		$labels = array_column($slices, 'name');
		$values = array_column($slices, 'plays');
		if ($others !== [])
		{
			$labels[] = $this->translate('reports_others');
			$values[] = array_sum(array_column($others, 'plays'));
		}

		return ['statistics' => [[
			'LANG_CONTENT'  => $this->translate('reports_content'),
			'LANG_PLAYS'    => $this->translate('reports_plays'),
			'LANG_DURATION' => $this->translate('reports_duration'),
			'row'           => $rows,
			'PIE'           => $this->encode(['type' => 'pie', 'labels' => $labels, 'values' => $values, 'has_others' => $others !== []]),
			'BARS'          => $this->prepareBars($statistics['periods'])
		]]];
	}

	/**
	 * @param array<string,int> $periods label => plays
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareBars(array $periods): string
	{
		return $this->encode(['type' => 'bar', 'labels' => array_map(strval(...), array_keys($periods)), 'series' => [['label' => $this->translate('reports_plays'), 'values' => array_values($periods)]]]);
	}

	/**
	 * @param string $page the link of a name, with {player_id}
	 * @param list<array{player_id: int, name: string, location: string, plays: int, duration_s: int, percent: float}> $players
	 * @param array<string,int> $periods label => plays for a chart above the table
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function preparePlayers(string $page, array $players, ReportPeriod $period, array $periods = []): array
	{
		if ($players === [])
			return $this->prepareEmpty();

		$rows = [];
		foreach ($players as $player)
			$rows[] = [
				'LINK'     => str_replace('{player_id}', (string) $player['player_id'], $page) . '&' . http_build_query(['from' => $period->firstDay(), 'until' => $period->lastDay()]),
				'NAME'     => $player['name'],
				'LOCATION' => $player['location'],
				'PLAYS'    => $player['plays'],
				'DURATION' => $this->formatDuration($player['duration_s']),
				'PERCENT'  => number_format($player['percent'], 1)
			];

		return ['players' => [[
			'LANG_PLAYER'   => $this->translate('reports_players'),
			'LANG_LOCATION' => $this->translate('location'),
			'LANG_PLAYS'    => $this->translate('reports_plays'),
			'LANG_DURATION' => $this->translate('reports_duration'),
			'row'           => $rows,
			'chart'         => $periods === [] ? [] : [['BARS' => $this->prepareBars($periods)]]
		]]];
	}

	/**
	 * @param list<array{playlist_id: int, name: string, plays: int, duration_s: int, percent: float}> $playlists
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function preparePlaylists(array $playlists): array
	{
		if ($playlists === [])
			return $this->prepareEmpty();

		$rows = [];
		foreach ($playlists as $playlist)
			$rows[] = [
				'NAME'     => $playlist['playlist_id'] === 0 ? $this->translate('reports_no_playlist') : $playlist['name'],
				'PLAYS'    => $playlist['plays'],
				'DURATION' => $this->formatDuration($playlist['duration_s']),
				'PERCENT'  => number_format($playlist['percent'], 1)
			];

		return ['playlists' => [[
			'LANG_PLAYLIST' => $this->translate('reports_playlists'),
			'LANG_PLAYS'    => $this->translate('reports_plays'),
			'LANG_DURATION' => $this->translate('reports_duration'),
			'row'           => $rows
		]]];
	}

	/**
	 * @param array{total: int, items: list<array{event_time: string, event_type: string, event_source: string, event_name: string, metadata: array<string,string>}>} $events
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareEvents(int $playerId, array $events, ReportPeriod $period, string $minType, int $page): array
	{
		if ($events['items'] === [])
			return $this->prepareEmpty();

		$rows = [];
		foreach ($events['items'] as $event)
		{
			$details = [];
			foreach ($event['metadata'] as $name => $value)
				$details[] = $name . ': ' . $value;
			$rows[] = ['TIME' => $this->formatTime($event['event_time'], $period), 'TYPE' => $event['event_type'], 'SOURCE' => $event['event_source'], 'NAME' => $event['event_name'], 'DETAILS' => implode("\n", $details)];
		}

		return [
			'events' => [[
				'LANG_TIME'    => $this->translate('reports_time'),
				'LANG_TYPE'    => $this->translate('event_type'),
				'LANG_SOURCE'  => $this->translate('event_source'),
				'LANG_NAME'    => $this->translate('event_name'),
				'LANG_DETAILS' => $this->translate('event_details'),
				'row'          => $rows
			]],
			'pager' => $this->preparePager($playerId, ['tab' => 'events', 'min_type' => $minType], $period, $events['total'], $page)
		];
	}

	/**
	 * @param array<string,string> $query what the links keep beside the period
	 * @return list<array<string,mixed>> empty for a single page
	 */
	private function preparePager(int $playerId, array $query, ReportPeriod $period, int $total, int $page): array
	{
		$pages = (int) ceil($total / PlayerReportService::ROWS_PER_PAGE);
		$link  = static fn(int $number): array => $number < 1 || $number > $pages ? [] : [['LINK' => '/player/reports/' . $playerId . '?' . http_build_query($query + ['from' => $period->firstDay(), 'until' => $period->lastDay(), 'page' => $number])]];

		return $pages > 1 ? [['PAGE' => $page, 'PAGES' => $pages, 'previous' => $link($page - 1), 'next' => $link($page + 1)]] : [];
	}

	/**
	 * @param array{latest: array<string,int|string|null>, reports: list<array<string,int|string|null>>} $system
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareSystem(array $system, ReportPeriod $period): array
	{
		$latest = $system['latest'];
		if ($latest === [])
			return $this->prepareEmpty();

		$free   = $latest['disk_total'] > 0 ? $this->formatSize((int) $latest['disk_free']) . ' / ' . $this->formatSize((int) $latest['disk_total']) : '';
		$values = [
			'reported_at'  => $this->formatTime((string) $latest['reported_at'], $period),
			'system_start' => $this->formatTime((string) $latest['system_start'], $period),
			'time_zone'    => (string) $latest['time_zone'],
			'disk_free'    => $free,
			'memory_total' => $latest['memory_total'] > 0 ? $this->formatSize((int) $latest['memory_total']) : '',
			'hdmi_output'  => (string) $latest['hdmi_output']
		];
		$rows = [];
		foreach (array_filter($values) as $name => $value)
			$rows[] = ['LANG_NAME' => $this->translate('system_' . $name), 'VALUE' => $value];

		$labels = $cpu = $memory = $disk = $temperature = [];
		foreach ($system['reports'] as $report)
		{
			$labels[]      = $this->formatTime((string) $report['reported_at'], $period);
			$cpu[]         = $report['cpu_usage'];
			// a total of 0 is a player which does not tell it
			$memory[]      = (int) $report['memory_total'] === 0 || $report['memory_used'] === null ? null : $this->percentOf((int) $report['memory_used'], $report['memory_total']);
			$disk[]        = (int) $report['disk_total'] === 0 || $report['disk_free'] === null ? null : $this->percentOf((int) $report['disk_total'] - (int) $report['disk_free'], $report['disk_total']);
			$temperature[] = $report['cpu_temperature'];
		}
		$charts = [
			$this->prepareLines($labels, '%', ['system_cpu' => $cpu, 'system_memory' => $memory, 'system_disk' => $disk]),
			$this->prepareLines($labels, '°C', ['system_temperature' => $temperature])
		];

		return ['system' => [['value' => $rows, 'chart' => array_merge(...$charts)]]];
	}

	/**
	 * @param array{available: ?float, intervals: array<string,?float>, outages: list<array{from: int, until: ?int, seconds: int}>} $connection
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareConnection(array $connection, ReportPeriod $period): array
	{
		if ($connection['available'] === null)
			return $this->prepareEmpty();

		$title = $this->translate('connection_available');
		$rows  = [];
		foreach ($connection['outages'] as $outage)
			$rows[] = ['FROM' => $this->formatTime('@' . $outage['from'], $period), 'UNTIL' => $outage['until'] === null ? '–' : $this->formatTime('@' . $outage['until'], $period), 'DURATION' => $this->formatDuration($outage['seconds'])];
		$values = array_map($this->roundPercent(...), array_values($connection['intervals']));

		return ['connection' => [[
			'LANG_AVAILABLE' => $title,
			'AVAILABLE'      => number_format($this->roundPercent($connection['available']) ?? 0, 1) . ' %',
			'TITLE'          => $title . ' (%)',
			'CHART'          => $this->encode(['type' => 'bar', 'labels' => array_map(strval(...), array_keys($connection['intervals'])), 'series' => [['label' => $title, 'values' => $values]], 'max' => 100, 'unit' => '%']),
			'outages'        => $rows === [] ? [] : [[
				'LANG_OUTAGES'  => $this->translate('connection_outages'),
				'LANG_FROM'     => $this->translator->translate('from', 'main'),
				'LANG_UNTIL'    => $this->translator->translate('until', 'main'),
				'LANG_DURATION' => $this->translate('reports_duration'),
				'row'           => $rows
			]]
		]]];
	}

	/**
	 * Rounded down: 100 % is only a player which was never away.
	 */
	private function roundPercent(?float $percent): ?float
	{
		return $percent === null ? null : floor(round($percent * 10, 6)) / 10;
	}

	/**
	 * @param list<array{name: string, checksum: string, thumb_extension: string, state: string, file_size: int, transferred_size: int}> $files
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareInventory(array $files): array
	{
		if ($files === [])
			return $this->prepareEmpty();

		$rows = [];
		foreach ($files as $file)
		{
			$isComplete = $file['state'] === 'complete';
			$state      = $isComplete ? $this->translate('inventory_complete') : $this->translate('inventory_transfer') . ' ' . $this->percentOf($file['transferred_size'], $file['file_size']) . ' %';
			$rows[]     = $this->prepareThumbnail($file) + ['NAME' => $file['name'], 'STATE' => $state, 'STATE_CLASS' => $isComplete ? '' : 'incomplete', 'SIZE' => $this->formatSize($file['file_size'])];
		}

		return ['inventory' => [['LANG_FILE' => $this->translate('inventory_file'), 'LANG_STATE' => $this->translate('status'), 'LANG_SIZE' => $this->translate('inventory_size'), 'row' => $rows]]];
	}

	/**
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareEmpty(): array
	{
		return ['empty' => [['LANG_EMPTY' => $this->translate('reports_empty')]]];
	}

	/**
	 * @param array{reported_at: string, device: array<string,string>, player: array<string,string>, settings: array<string,string>, network: list<array<string,list<string>>>}|array{} $device
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepareDevice(array $device, ReportPeriod $period): array
	{
		if ($device === [])
			return [];

		$groups = [];
		foreach (['device', 'player', 'settings'] as $group)
		{
			$rows = [];
			foreach ($device[$group] as $name => $value)
				$rows[] = ['NAME' => isset(self::DEVICE_NAMES[$name]) ? $this->translate(self::DEVICE_NAMES[$name]) : $name, 'VALUE' => $this->formatProperty($name, $value)];
			if ($rows !== [])
				$groups[] = ['LANG_GROUP' => $this->translate('device_group_' . $group), 'row' => $rows];
		}

		$interfaces = [];
		foreach ($device['network'] as $interface)
		{
			$text         = static fn(string $field): string => implode("\n", $interface[$field] ?? []);
			$interfaces[] = ['NAME' => $text('id'), 'TYPE' => $text('type'), 'MAC' => $text('mac'), 'IP' => $text('ip'), 'NETMASK' => $text('netmask'), 'IPV6' => $text('ip_v6')];
		}
		if ($groups === [] && $interfaces === [])
			return [];

		return ['device' => [[
			'LANG_REPORTED_AT' => $this->translate('system_reported_at'),
			'REPORTED_AT'      => $this->formatTime($device['reported_at'], $period),
			'group'            => $groups,
			'network'          => $interfaces === [] ? [] : [[
				'LANG_NETWORK'   => $this->translate('device_group_network'),
				'LANG_INTERFACE' => $this->translate('device_interface'),
				'LANG_TYPE'      => $this->translate('device_interface_type'),
				'LANG_NETMASK'   => $this->translate('device_netmask'),
				'row'            => $interfaces
			]]
		]]];
	}

	private function formatProperty(string $name, string $value): string
	{
		if (!ctype_digit($value))
			return $value;

		return match ($name)
		{
			'garlic.uptime.player', 'garlic.uptime.system' => $this->formatDuration((int) $value),
			'garlic.memory.player', 'garlic.memory.player.max' => $this->formatSize((int) $value),
			default => $value
		};
	}

	/**
	 * A value the player never told gets no line, a chart without lines is left out.
	 *
	 * @param list<string> $labels
	 * @param array<string,list<int|string|null>> $series translation => values
	 * @return list<array{TITLE: string, CHART: string}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareLines(array $labels, string $unit, array $series): array
	{
		$lines = [];
		foreach ($series as $name => $values)
		{
			if (array_filter($values, static fn(int|string|null $value): bool => $value !== null) !== [])
				$lines[] = ['label' => $this->translate($name), 'values' => $values];
		}
		if ($lines === [])
			return [];

		return [['TITLE' => implode(', ', array_column($lines, 'label')) . ' (' . $unit . ')', 'CHART' => $this->encode(['type' => 'line', 'labels' => $labels, 'series' => $lines, 'max' => $unit === '%' ? 100 : null, 'unit' => $unit])]];
	}

	/**
	 * @param array{checksum: string, thumb_extension: string, item_thumbnail?: string, ...} $file
	 * @return array{thumbnail: list<array{URL: string}>}
	 */
	private function prepareThumbnail(array $file): array
	{
		$url = $file['checksum'] !== '' ? $this->mediaUrlSigner->thumbUrl($file['checksum'], $file['thumb_extension'] ?: 'jpg') : $file['item_thumbnail'] ?? '';

		return ['thumbnail' => $url === '' ? [] : [['URL' => $url]]];
	}

	private function percentOf(int $part, int|string|null $total): int
	{
		return (int) $total > 0 ? max(0, min(100, (int) round(100 * $part / (int) $total))) : 0;
	}

	private function formatDuration(int $seconds): string
	{
		return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
	}

	private function formatSize(int $bytes): string
	{
		return $bytes >= 1073741824 ? number_format($bytes / 1073741824, 1) . ' GB' : number_format($bytes / 1048576, 1) . ' MB';
	}

	private function formatTime(string $time, ReportPeriod $period, string $format = 'Y-m-d H:i'): string
	{
		try
		{
			return new DateTimeImmutable($time, new DateTimeZone('UTC'))->setTimezone($period->from->getTimezone())->format($format);
		}
		catch (Exception)
		{
			return $time;
		}
	}

	/**
	 * @param array<string,mixed> $chart
	 */
	private function encode(array $chart): string
	{
		return (string) json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function translate(string $key): string
	{
		return $this->translator->translate($key, 'player');
	}
}
