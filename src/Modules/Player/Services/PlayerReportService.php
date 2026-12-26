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

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Reports\Sources\ReportSource;
use App\Modules\Player\Repositories\PlayerInventoryRepository;
use App\Modules\Player\Repositories\ReportContentRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Generator;

/**
 * What the pages show of the reports of a player. The play log, the events and the system reports come from the
 * ReportSource, the inventory is always in garlic-hub.
 */
readonly class PlayerReportService
{
	public const int ROWS_PER_PAGE = 100;

	private const int MAX_POINTS = 500;

	/** the connects are collected every ten minutes, the cron comes every five */
	private const int COLLECT_SECONDS = 1200;

	public function __construct(
		private Config $config,
		private ReportSource $source,
		private ReportContentRepository $contentRepository,
		private PlayerInventoryRepository $inventoryRepository
	) {}

	/**
	 * @return list<string> empty while the reports are off
	 * @throws CoreException
	 */
	public function tabs(): array
	{
		if (!$this->config->isSwitchOn('enabled', 'player', 'Reports'))
			return [];

		// nobody can be asked without the address of the API
		$isReadable = $this->config->getConfigValue('server', 'player', 'Reports') !== 'external' || $this->config->getConfigValue('report_api_url', 'player', 'Reports') !== '';

		return $isReadable ? ['played', 'statistics', 'events', 'system', 'connection', 'inventory'] : ['inventory'];
	}

	/**
	 * @return array{total: int, items: list<array{name: string, checksum: string, thumb_extension: string, start_time: string, end_time: string, duration_s: int}>}
	 * @throws CoreException
	 * @throws Exception
	 */
	public function findPlayed(string $uuid, ReportPeriod $period, int $page): array
	{
		$log   = $this->source->findPlayLog($uuid, $period, self::ROWS_PER_PAGE, ($page - 1) * self::ROWS_PER_PAGE);
		$names = $this->describe(array_values(array_unique(array_column($log['items'], 'content_id'))));

		$plays = [];
		foreach ($log['items'] as $play)
			$plays[] = $names[$play['content_id']] + ['start_time' => $play['start_time'], 'end_time' => $play['end_time'], 'duration_s' => $play['duration_s']];

		return ['total' => $log['total'], 'items' => $plays];
	}

	/**
	 * @return iterable<array{name: string, content_id: string, start_time: string, end_time: string, duration_s: int}>
	 * @throws CoreException
	 */
	public function exportPlayed(string $uuid, ReportPeriod $period): iterable
	{
		return $this->addNames($this->source->exportPlayLog($uuid, $period));
	}

	/**
	 * @param iterable<array{content_id: string, start_time: string, end_time: string, duration_s: int}> $plays
	 * @return Generator<int,array{name: string, content_id: string, start_time: string, end_time: string, duration_s: int}>
	 * @throws Exception
	 */
	private function addNames(iterable $plays): Generator
	{
		$names = [];
		foreach ($plays as $play)
		{
			$contentId           = $play['content_id'];
			$names[$contentId] ??= $this->describe([$contentId])[$contentId]['name'];

			yield ['name' => $names[$contentId]] + $play;
		}
	}

	/**
	 * @return array{contents: list<array{content_id: string, name: string, checksum: string, thumb_extension: string, plays: int, duration_s: int, percent: float}>, periods: array<string,int>}
	 * @throws CoreException
	 * @throws Exception
	 */
	public function findStatistics(string $uuid, ReportPeriod $period): array
	{
		$plays = $this->source->findPlays($uuid, $period);
		$total = max(1, array_sum(array_column($plays, 'plays')));
		$names = $this->describe(array_column($plays, 'content_id'));

		$contents = [];
		foreach ($plays as $play)
			$contents[] = ['content_id' => $play['content_id']] + $names[$play['content_id']] + ['plays' => $play['plays'], 'duration_s' => $play['duration_s'], 'percent' => 100 * $play['plays'] / $total];

		$counts  = $plays === [] ? [] : $this->source->findPlaysPerPeriod($uuid, $period);
		$periods = [];
		foreach ($period->steps() as $name => $label)
			$periods[$label] = ($periods[$label] ?? 0) + ($counts[$name] ?? 0);

		return ['contents' => $contents, 'periods' => $periods];
	}

	/**
	 * @return array{total: int, items: list<array{event_time: string, event_type: string, event_source: string, event_name: string, metadata: array<string,string>}>}
	 * @throws CoreException
	 */
	public function findEvents(string $uuid, ReportPeriod $period, string $minType, int $page): array
	{
		return $this->source->findEvents($uuid, $period, $minType, self::ROWS_PER_PAGE, ($page - 1) * self::ROWS_PER_PAGE);
	}

	/**
	 * @return iterable<array{event_time: string, event_type: string, event_source: string, event_name: string, metadata: array<string,string>}>
	 * @throws CoreException
	 */
	public function exportEvents(string $uuid, ReportPeriod $period, string $minType): iterable
	{
		return $this->source->exportEvents($uuid, $period, $minType);
	}

	/**
	 * @return iterable<array{reported_at: string, system_start: string, time_zone: string, hdmi_output: string, disk_total: ?int, disk_free: ?int, cpu_usage: ?int, cpu_temperature: ?int, memory_total: ?int, memory_used: ?int}>
	 * @throws CoreException
	 */
	public function exportSystem(string $uuid, ReportPeriod $period): iterable
	{
		return $this->source->exportSystemReports($uuid, $period);
	}

	/**
	 * The latest report, and as many for the charts as can be seen in them.
	 *
	 * @return array{latest: array<string,int|string|null>, reports: list<array<string,int|string|null>>}
	 * @throws CoreException
	 */
	public function findSystem(string $uuid, ReportPeriod $period): array
	{
		$reports = $this->source->findSystemReports($uuid, $period);
		$latest  = $reports === [] ? [] : $reports[count($reports) - 1];
		$step    = max(1, (int) ceil(count($reports) / self::MAX_POINTS));

		return ['latest' => $latest, 'reports' => array_values(array_filter($reports, static fn(int $number): bool => $number % $step === 0, ARRAY_FILTER_USE_KEY))];
	}

	/**
	 * The outages with the newest first, and which part of the time the player was there. An outage without an end is
	 * still going on or goes on after the period.
	 *
	 * @return array{available: ?float, intervals: array<string,?float>, outages: list<array{from: int, until: ?int, seconds: int}>} percent, null where the player was not known yet
	 * @throws CoreException
	 */
	public function findConnection(string $uuid, ReportPeriod $period, DateTimeImmutable $now): array
	{
		$connects = $this->source->findConnectGaps($uuid, $period);
		if ($connects === null)
			return ['available' => null, 'intervals' => [], 'outages' => []];

		$end     = min($period->to->getTimestamp(), $now->getTimestamp());
		$start   = max($period->from->getTimestamp(), $connects['first']);
		$outages = [];
		foreach ($connects['gaps'] as $gap)
		{
			if ($gap['until'] > $start)
				$outages[] = ['from' => $gap['from'], 'until' => $gap['until'], 'seconds' => $gap['until'] - $gap['from']];
		}
		// the latest connects are perhaps still on their way
		$delay = $now->getTimestamp() - $end < self::COLLECT_SECONDS ? self::COLLECT_SECONDS : 0;
		if ($end - $connects['last'] > max(2 * $connects['last_refresh'], ReportSource::MIN_GAP) + $delay)
			$outages[] = ['from' => $connects['last'], 'until' => null, 'seconds' => $end - $connects['last']];

		$intervals = [];
		foreach ($period->intervals() as $label => [$from, $until])
			$intervals[$label] = $this->availability($outages, max($from, $start), min($until, $end));

		return ['available' => $this->availability($outages, $start, $end), 'intervals' => $intervals, 'outages' => array_reverse($outages)];
	}

	/**
	 * @param list<array{from: int, until: ?int, seconds: int}> $outages
	 */
	private function availability(array $outages, int $from, int $until): ?float
	{
		if ($until <= $from)
			return null;

		$missing = 0;
		foreach ($outages as $outage)
			$missing += max(0, min($outage['until'] ?? $until, $until) - max($outage['from'], $from));

		return 100 * (1 - $missing / ($until - $from));
	}

	/**
	 * What the player still loads comes first.
	 *
	 * @return list<array{name: string, checksum: string, thumb_extension: string, state: string, file_size: int, transferred_size: int}>
	 * @throws Exception
	 */
	public function findInventory(int $playerId): array
	{
		$files = $this->inventoryRepository->findByPlayer($playerId);
		$media = $this->contentRepository->findMedia(array_values(array_filter(array_column($files, 'checksum'))));

		$inventory = [];
		foreach ($files as $file)
		{
			$checksum    = (string) $file['checksum'];
			$uri         = (string) $file['resource_uri'];
			$inventory[] = [
				'name'             => $media[$checksum]['name'] ?? (basename((string) parse_url($uri, PHP_URL_PATH)) ?: $uri),
				'checksum'         => isset($media[$checksum]) ? $checksum : '',
				'thumb_extension'  => $media[$checksum]['thumb_extension'] ?? '',
				'state'            => (string) $file['state'],
				'file_size'        => (int) $file['file_size'],
				'transferred_size' => (int) $file['transferred_size']
			];
		}
		usort($inventory, static fn(array $a, array $b): int => [$a['state'] === 'complete', mb_strtolower($a['name'])] <=> [$b['state'] === 'complete', mb_strtolower($b['name'])]);

		return $inventory;
	}

	/**
	 * @param list<string> $contentIds
	 * @return array<string,array{name: string, checksum: string, thumb_extension: string}>
	 * @throws Exception
	 */
	private function describe(array $contentIds): array
	{
		$itemIds = [];
		foreach ($contentIds as $contentId)
		{
			if (preg_match('/^item(\d{1,18})$/D', $contentId, $matches) === 1)
				$itemIds[$contentId] = (int) $matches[1];
		}
		$media = $this->contentRepository->findMedia(array_values(array_diff($contentIds, array_keys($itemIds))));
		$items = $this->contentRepository->findItemNames(array_values($itemIds));

		$contents = [];
		foreach ($contentIds as $contentId)
		{
			$name = $media[$contentId]['name'] ?? $items[$itemIds[$contentId] ?? 0] ?? '';
			$contents[$contentId] = [
				'name'            => $name !== '' ? $name : (strlen($contentId) > 20 ? substr($contentId, 0, 12) . '…' : $contentId),
				'checksum'        => isset($media[$contentId]) ? $contentId : '',
				'thumb_extension' => $media[$contentId]['thumb_extension'] ?? ''
			];
		}

		return $contents;
	}
}
