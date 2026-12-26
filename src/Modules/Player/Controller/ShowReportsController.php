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
use App\Modules\Player\Services\PlayerReportService;
use App\Modules\Player\Services\PlayerService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Flash\Messages;

/**
 * The reports of a player, for everybody who may edit it.
 */
readonly class ShowReportsController
{
	/** the chart has a bar per day */
	private const int MAX_CONNECTION_DAYS = 92;

	public function __construct(
		private PlayerService $playerService,
		private PlayerReportService $reportService,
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
		$tabs   = $this->reportService->tabs();
		$player = $this->findPlayer($tabs, $args);
		if ($player === [])
			return $this->refuse($response);

		[$tab, $period, $minType, $page] = $this->readQuery($request, $tabs);

		try
		{
			$content = $this->loadTab($tab, $player, $period, $minType, $page);
		}
		catch (CoreException $e)
		{
			$this->logger->error('The reports can not be read: ' . $e->getMessage());
			$this->flash->addMessageNow('error', $this->translator->translate('reports_not_readable', 'player'));
			$content = [];
		}

		return new PageResponse($this->templatePreparer->prepare($player, $tabs, $tab, $period, $minType, $content));
	}

	/**
	 * The open tab as a CSV file with all rows of the period.
	 *
	 * @param array<string,string> $args
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function download(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		$tabs   = $this->reportService->tabs();
		$player = $this->findPlayer($tabs, $args);
		if ($player === [])
			return $this->refuse($response);

		[$tab, $period, $minType] = $this->readQuery($request, $tabs);

		// a long period takes its time
		set_time_limit(0);
		try
		{
			$rows = $this->loadRows($tab, $player, $period, $minType);
		}
		catch (CoreException $e)
		{
			$this->logger->error('The reports can not be read: ' . $e->getMessage());
			$this->flash->addMessage('error', $this->translator->translate('reports_not_readable', 'player'));
			$query = http_build_query(['tab' => $tab, 'from' => $period->firstDay(), 'until' => $period->lastDay(), 'min_type' => $minType]);

			return $response->withHeader('Location', '/player/reports/' . (int) $player['player_id'] . '?' . $query)->withStatus(302);
		}

		$name = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $player['player_name']), '-');
		$days = $tab === 'inventory' ? new DateTimeImmutable()->format('Y-m-d') : $period->firstDay() . '-' . $period->lastDay();

		return $response->withBody(CsvFile::stream($rows))
			->withHeader('Content-Type', 'text/csv; charset=utf-8')
			->withHeader('Content-Disposition', 'attachment; filename="' . implode('-', array_filter([$name, $tab, $days])) . '.csv"')
			->withHeader('Cache-Control', 'no-store');
	}

	/**
	 * @param list<string> $tabs
	 * @param array<string,string> $args
	 * @return array<string,mixed> empty without the rights or while the reports are off
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	private function findPlayer(array $tabs, array $args): array
	{
		try
		{
			return $tabs === [] ? [] : $this->playerService->fetchAclCheckedPlayerData((int) ($args['player_id'] ?? 0));
		}
		catch (NotFoundException|AccessDeniedException)
		{
			return [];
		}
	}

	private function refuse(ResponseInterface $response): ResponseInterface
	{
		$this->flash->addMessage('error', 'Player ID not accessible.');

		return $response->withHeader('Location', '/player')->withStatus(302);
	}

	/**
	 * @param list<string> $tabs
	 * @return array{string, ReportPeriod, string, int} tab, period, lowest severity of the events, page
	 */
	private function readQuery(ServerRequestInterface $request, array $tabs): array
	{
		$input   = RequestInput::of($request->getQueryParams());
		$tab     = in_array($input->text('tab'), $tabs, true) ? $input->text('tab') : $tabs[0] ?? '';
		$minType = in_array($input->text('min_type'), TemplatePreparer::MIN_TYPES, true) ? $input->text('min_type') : '';
		$period  = ReportPeriod::of($input->text('from'), $input->text('until'), new DateTimeImmutable(), $tab === 'connection' ? self::MAX_CONNECTION_DAYS : ReportPeriod::MAX_DAYS);

		return [$tab, $period, $minType, max(1, min(100000, $input->id('page')))];
	}

	/**
	 * @param array<string,mixed> $player
	 * @return iterable<list<int|string|null>>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	private function loadRows(string $tab, array $player, ReportPeriod $period, string $minType): iterable
	{
		$uuid = (string) $player['uuid'];

		return match ($tab)
		{
			'played' => $this->csvPreparer->preparePlayed($this->reportService->exportPlayed($uuid, $period), $period),
			'statistics' => $this->csvPreparer->prepareStatistics($this->reportService->findStatistics($uuid, $period)['contents']),
			'events' => $this->csvPreparer->prepareEvents($this->reportService->exportEvents($uuid, $period, $minType), $period),
			'system' => $this->csvPreparer->prepareSystem($this->reportService->exportSystem($uuid, $period), $period),
			'connection' => $this->csvPreparer->prepareConnection($this->reportService->findConnection($uuid, $period, new DateTimeImmutable())['outages'], $period),
			default  => $this->csvPreparer->prepareInventory($this->reportService->findInventory((int) $player['player_id']))
		};
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	private function loadTab(string $tab, array $player, ReportPeriod $period, string $minType, int $page): array
	{
		$uuid = (string) $player['uuid'];

		return match ($tab)
		{
			'played' => $this->templatePreparer->preparePlayed((int) $player['player_id'], $this->reportService->findPlayed($uuid, $period, $page), $period, $page),
			'statistics' => $this->templatePreparer->prepareStatistics($this->reportService->findStatistics($uuid, $period)),
			'events' => $this->templatePreparer->prepareEvents((int) $player['player_id'], $this->reportService->findEvents($uuid, $period, $minType, $page), $period, $minType, $page),
			'system' => $this->templatePreparer->prepareSystem($this->reportService->findSystem($uuid, $period), $period),
			'connection' => $this->templatePreparer->prepareConnection($this->reportService->findConnection($uuid, $period, new DateTimeImmutable()), $period),
			default  => $this->templatePreparer->prepareInventory($this->reportService->findInventory((int) $player['player_id']))
		};
	}
}
