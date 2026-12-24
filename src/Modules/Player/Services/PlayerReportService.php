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
use Doctrine\DBAL\Exception;

/**
 * What the pages show of the reports of a player. The play log, the events and the system reports come from the
 * ReportSource, the inventory is always in garlic-hub.
 */
readonly class PlayerReportService
{
	public const int EVENTS_PER_PAGE = 100;

	private const int MAX_POINTS = 500;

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

		return $isReadable ? ['played', 'events', 'system', 'inventory'] : ['inventory'];
	}

	/**
	 * @return array{contents: list<array{name: string, checksum: string, thumb_extension: string, plays: int, duration_s: int, percent: float}>, periods: array<string,int>}
	 * @throws CoreException
	 * @throws Exception
	 */
	public function findPlayed(string $uuid, ReportPeriod $period): array
	{
		$plays = $this->source->findPlays($uuid, $period);
		$total = max(1, array_sum(array_column($plays, 'plays')));
		$names = $this->describe(array_column($plays, 'content_id'));

		$contents = [];
		foreach ($plays as $play)
			$contents[] = $names[$play['content_id']] + ['plays' => $play['plays'], 'duration_s' => $play['duration_s'], 'percent' => 100 * $play['plays'] / $total];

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
		return $this->source->findEvents($uuid, $period, $minType, self::EVENTS_PER_PAGE, ($page - 1) * self::EVENTS_PER_PAGE);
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
