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

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\ConnectLogCollector;
use App\Shared\Scheduler\ScheduledTask;
use App\Shared\Scheduler\TaskInterval;
use DateTimeImmutable;

final readonly class ConnectLogTask implements ScheduledTask
{
	public function __construct(private ConnectLogCollector $collector, private Config $config) {}

	/**
	 * The files are on the server which answered the player. Several servers share the database with the last runs, so
	 * each one has a task of its own. The Core edition is one server.
	 */
	public function name(): string
	{
		return 'player.connects' . ($this->config->getEdition() === Config::PLATFORM_EDITION_CORE ? '' : '.' . substr((string) gethostname(), 0, 40));
	}

	public function interval(): TaskInterval
	{
		return TaskInterval::TEN_MINUTES;
	}

	/**
	 * @throws CoreException
	 */
	public function run(): void
	{
		$this->collector->collect(new DateTimeImmutable());
	}
}
