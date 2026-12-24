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

namespace App\Modules\Player\Scheduler;

use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\ReportIngestService;
use App\Shared\Scheduler\ScheduledTask;
use App\Shared\Scheduler\TaskInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use JsonException;

/**
 * Takes the reports of the players in. Without new files it does nothing.
 */
final readonly class ReportIngestTask implements ScheduledTask
{
	public function __construct(private ReportIngestService $service) {}

	public function name(): string
	{
		return 'player.reports';
	}

	public function interval(): TaskInterval
	{
		return TaskInterval::TEN_MINUTES;
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function run(): void
	{
		$this->service->ingest(new DateTimeImmutable());
	}
}
