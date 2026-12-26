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
use App\Modules\Mediapool\Services\MediaService;
use App\Modules\Player\Helper\Reports\CsvFile;
use App\Modules\Player\Helper\Reports\CsvPreparer;
use App\Modules\Player\Helper\Reports\TemplatePreparer;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Services\MediaReportService;
use App\Modules\Player\Services\PlayerService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Flash\Messages;

/**
 * The plays of a file of the mediapool on all players of the user, for everybody who may see the file.
 */
readonly class ShowMediaReportsController
{
	public function __construct(
		private MediaService $mediaService,
		private PlayerService $playerService,
		private MediaReportService $reportService,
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
		$medium   = $this->findMedium($args);
		$checksum = (string) ($medium['checksum'] ?? '');
		if ($checksum === '')
			return $this->refuse($response);

		[$tab, $period] = $this->readQuery($request);
		$players = $this->playerService->findEditable();
		$uuids   = array_map(strval(...), array_keys($players));
		try
		{
			if ($tab === 'players')
			{
				$played  = $this->reportService->findPlayers($checksum, $players, $period);
				$content = $this->templatePreparer->preparePlayers('/player/reports/{player_id}?tab=statistics', $played, $period, $played === [] ? [] : $this->reportService->countPerPeriod($checksum, $uuids, $period));
			}
			else
				$content = $this->templatePreparer->preparePlaylists($this->reportService->findPlaylists($checksum, $uuids, $period));
		}
		catch (CoreException $e)
		{
			$this->logger->error('The reports can not be read: ' . $e->getMessage());
			$this->flash->addMessageNow('error', $this->translator->translate('reports_not_readable', 'player'));
			$content = [];
		}

		return new PageResponse($this->templatePreparer->prepareMedium($medium, MediaReportService::TABS, $tab, $period, $content));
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
		$medium   = $this->findMedium($args);
		$checksum = (string) ($medium['checksum'] ?? '');
		if ($checksum === '')
			return $this->refuse($response);

		[$tab, $period] = $this->readQuery($request);
		$players = $this->playerService->findEditable();
		try
		{
			$rows = $tab === 'players'
				? $this->csvPreparer->preparePlayers($this->reportService->findPlayers($checksum, $players, $period))
				: $this->csvPreparer->preparePlaylists($this->reportService->findPlaylists($checksum, array_map(strval(...), array_keys($players)), $period));
		}
		catch (CoreException $e)
		{
			$this->logger->error('The reports can not be read: ' . $e->getMessage());
			$this->flash->addMessage('error', $this->translator->translate('reports_not_readable', 'player'));
			$query = http_build_query(['tab' => $tab, 'from' => $period->firstDay(), 'until' => $period->lastDay()]);

			return $response->withHeader('Location', '/mediapool/reports/' . $medium['media_id'] . '?' . $query)->withStatus(302);
		}

		return CsvFile::send($response, $rows, (string) $medium['filename'], $tab, $period->firstDay() . '-' . $period->lastDay());
	}

	/**
	 * @param array<string,string> $args
	 * @return array<string,mixed> empty without the rights or while the reports are off
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	private function findMedium(array $args): array
	{
		try
		{
			return $this->reportService->isAvailable() ? $this->mediaService->fetchMedia($args['media_id'] ?? '') : [];
		}
		catch (NotFoundException|AccessDeniedException)
		{
			return [];
		}
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function refuse(ResponseInterface $response): ResponseInterface
	{
		$this->flash->addMessage('error', $this->translator->translate('media_not_found', 'mediapool'));

		return $response->withHeader('Location', '/mediapool')->withStatus(302);
	}

	/**
	 * @return array{string, ReportPeriod} tab, period
	 */
	private function readQuery(ServerRequestInterface $request): array
	{
		$input = RequestInput::of($request->getQueryParams());
		$tab   = in_array($input->text('tab'), MediaReportService::TABS, true) ? $input->text('tab') : MediaReportService::TABS[0];

		return [$tab, ReportPeriod::of($input->text('from'), $input->text('until'), new DateTimeImmutable())];
	}
}
