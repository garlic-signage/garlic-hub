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

namespace App\Modules\Player\Controller;

use App\Framework\Controller\RequestInput;
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\UserException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Helper\Reports\CsvFile;
use App\Modules\Player\Helper\Reports\CsvPreparer;
use App\Modules\Player\Helper\Reports\TemplatePreparer;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Services\PlayerService;
use App\Modules\Player\Services\PlaylistReportService;
use App\Modules\Playlists\Services\PlaylistsService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Flash\Messages;

/**
 * The plays of a playlist on all players of the user, for everybody who may edit the playlist.
 */
readonly class ShowPlaylistReportsController
{
	public function __construct(
		private PlaylistsService $playlistsService,
		private PlayerService $playerService,
		private PlaylistReportService $reportService,
		private TemplatePreparer $templatePreparer,
		private CsvPreparer $csvPreparer,
		private Translator $translator,
		private Messages $flash,
		private LoggerInterface $logger
	) {}

	/**
	 * @param array<string,string> $args
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		$playlist = $this->findPlaylist($args);
		if ($playlist === [])
			return $this->refuse($response);

		$players = $this->playerService->findEditable();
		[$tab, $period, $playerId] = $this->readQuery($request, $players);
		$playlistId = (int) $playlist['playlist_id'];
		$played     = [];
		try
		{
			$played  = $this->reportService->findPlayers($playlistId, $players, $period);
			$content = $tab === 'players'
				? $this->templatePreparer->preparePlayers('/playlists/reports/' . $playlistId . '?tab=statistics&player_id={player_id}', $played, $period)
				: $this->templatePreparer->prepareStatistics($this->reportService->findStatistics($playlistId, $this->uuids($players, $playerId), $period));
		}
		catch (CoreException $e)
		{
			$this->logger->error('The reports can not be read: ' . $e->getMessage());
			$this->flash->addMessageNow('error', $this->translator->translate('reports_not_readable', 'player'));
			$content = [];
		}

		// the chosen player stays in the list without a play in the period
		$choices = $tab === 'players' ? [] : array_column($played, null, 'player_id') + array_filter(array_column($players, null, 'player_id'), static fn(int $id): bool => $id === $playerId, ARRAY_FILTER_USE_KEY);
		usort($choices, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

		return new PageResponse($this->templatePreparer->preparePlaylist($playlist, PlaylistReportService::TABS, $tab, $period, $choices, $playerId, $content));
	}

	/**
	 * The open tab as a CSV file.
	 *
	 * @param array<string,string> $args
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function download(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		$playlist = $this->findPlaylist($args);
		if ($playlist === [])
			return $this->refuse($response);

		$players = $this->playerService->findEditable();
		[$tab, $period, $playerId] = $this->readQuery($request, $players);
		$playlistId = (int) $playlist['playlist_id'];
		try
		{
			$rows = $tab === 'players'
				? $this->csvPreparer->preparePlayers($this->reportService->findPlayers($playlistId, $players, $period))
				: $this->csvPreparer->prepareStatistics($this->reportService->findStatistics($playlistId, $this->uuids($players, $playerId), $period)['contents']);
		}
		catch (CoreException $e)
		{
			$this->logger->error('The reports can not be read: ' . $e->getMessage());
			$this->flash->addMessage('error', $this->translator->translate('reports_not_readable', 'player'));
			$query = http_build_query(['tab' => $tab, 'from' => $period->firstDay(), 'until' => $period->lastDay(), 'player_id' => $playerId]);

			return $response->withHeader('Location', '/playlists/reports/' . $playlistId . '?' . $query)->withStatus(302);
		}

		$playerName = $playerId === 0 || $tab === 'players' ? '' : array_column($players, 'name', 'player_id')[$playerId];

		return CsvFile::send($response, $rows, (string) $playlist['playlist_name'], $playerName, $tab, $period->firstDay() . '-' . $period->lastDay());
	}

	/**
	 * @param array<string,string> $args
	 * @return array<string,mixed> empty without the rights or while the reports are off
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	private function findPlaylist(array $args): array
	{
		try
		{
			return $this->reportService->isAvailable() ? $this->playlistsService->loadWithUserById((int) ($args['playlist_id'] ?? 0)) : [];
		}
		catch (NotFoundException|AccessDeniedException)
		{
			return [];
		}
	}

	private function refuse(ResponseInterface $response): ResponseInterface
	{
		$this->flash->addMessage('error', 'Playlist ID not accessible.');

		return $response->withHeader('Location', '/playlists')->withStatus(302);
	}

	/**
	 * @param array<string,array{player_id: int, ...}> $players
	 * @return array{string, ReportPeriod, int} tab, period, chosen player or 0 for all
	 */
	private function readQuery(ServerRequestInterface $request, array $players): array
	{
		$input    = RequestInput::of($request->getQueryParams());
		$tab      = in_array($input->text('tab'), PlaylistReportService::TABS, true) ? $input->text('tab') : PlaylistReportService::TABS[0];
		$playerId = $input->id('player_id');

		return [$tab, ReportPeriod::of($input->text('from'), $input->text('until'), new DateTimeImmutable()), in_array($playerId, array_column($players, 'player_id'), true) ? $playerId : 0];
	}

	/**
	 * @param array<string,array{player_id: int, ...}> $players
	 * @return list<string>
	 */
	private function uuids(array $players, int $playerId): array
	{
		$chosen = $playerId === 0 ? $players : array_filter($players, static fn(array $player): bool => $player['player_id'] === $playerId);

		return array_map(strval(...), array_keys($chosen));
	}
}
