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
use App\Modules\Mediapool\Contracts\MediaReportsInterface;
use App\Modules\Player\Reports\ContentFilter;
use App\Modules\Player\Reports\ReportPeriod;
use Doctrine\DBAL\Exception;

/**
 * Where a file of the mediapool was played. The checksum finds it, so the older ids count, too.
 */
readonly class MediaReportService implements MediaReportsInterface
{
	public const array TABS = ['players', 'playlists'];

	public function __construct(
		private PlayerReportService $reportService,
		private GroupPlays $groupPlays,
		private PlayStatistics $statistics
	) {}

	public function isAvailable(): bool
	{
		return $this->reportService->hasStatistics();
	}

	/**
	 * @param non-empty-string $checksum
	 * @param array<string,array{player_id: int, name: string, location: string}> $players UUID => player
	 * @return list<array{player_id: int, name: string, location: string, plays: int, duration_s: int, percent: float}>
	 * @throws CoreException
	 */
	public function findPlayers(string $checksum, array $players, ReportPeriod $period): array
	{
		return $this->groupPlays->findPlayers($players, ContentFilter::ofFile($checksum), $period);
	}

	/**
	 * @param non-empty-string $checksum
	 * @param list<string> $uuids
	 * @return array<string,int> label => plays
	 * @throws CoreException
	 */
	public function countPerPeriod(string $checksum, array $uuids, ReportPeriod $period): array
	{
		return $this->statistics->preparePeriods($this->groupPlays->countPerPeriod($uuids, ContentFilter::ofFile($checksum), $period), $period);
	}

	/**
	 * @param non-empty-string $checksum
	 * @param list<string> $uuids
	 * @return list<array{playlist_id: int, name: string, plays: int, duration_s: int, percent: float}>
	 * @throws CoreException
	 * @throws Exception
	 */
	public function findPlaylists(string $checksum, array $uuids, ReportPeriod $period): array
	{
		return $this->statistics->sumPerPlaylist($this->groupPlays->find($uuids, ContentFilter::ofFile($checksum), $period));
	}
}
