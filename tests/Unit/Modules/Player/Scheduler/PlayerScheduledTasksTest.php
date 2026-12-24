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

namespace Tests\Unit\Modules\Player\Scheduler;

use App\Framework\Config\Config;
use App\Modules\Player\Reports\ConnectLogCollector;
use App\Modules\Player\Reports\ReportIngestService;
use App\Modules\Player\Scheduler\ConnectLogTask;
use App\Modules\Player\Scheduler\PlayerScheduledTasks;
use App\Modules\Player\Scheduler\ReportCleanupTask;
use App\Modules\Player\Scheduler\ReportIngestTask;
use App\Shared\Scheduler\ScheduledTask;
use App\Shared\Scheduler\TaskInterval;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Support\RecordingConfigLoader;

#[Group('units')]
class PlayerScheduledTasksTest extends TestCase
{
	public function testNamesAndIntervals(): void
	{
		// readonly and without an interface: the service is not used here
		$service = new ReflectionClass(ReportIngestService::class)->newInstanceWithoutConstructor();
		$tasks   = new PlayerScheduledTasks(new ReportIngestTask($service), new ReportCleanupTask($service), $this->connectTask(Config::PLATFORM_EDITION_CORE))->tasks();

		static::assertSame(['player.reports', 'player.reports.cleanup', 'player.connects'], array_map(static fn(ScheduledTask $task): string => $task->name(), $tasks));
		static::assertSame([TaskInterval::TEN_MINUTES, TaskInterval::HOURLY, TaskInterval::TEN_MINUTES], array_map(static fn(ScheduledTask $task): TaskInterval => $task->interval(), $tasks));
	}

	/**
	 * Several servers share the last runs, every one has to collect its own files.
	 */
	public function testEveryServerCollectsItsConnects(): void
	{
		static::assertStringStartsWith('player.connects.' . substr((string) gethostname(), 0, 10), $this->connectTask(Config::PLATFORM_EDITION_ENTERPRISE)->name());
	}

	private function connectTask(string $edition): ConnectLogTask
	{
		return new ConnectLogTask(new ReflectionClass(ConnectLogCollector::class)->newInstanceWithoutConstructor(), new Config(new RecordingConfigLoader([]), [], ['APP_PLATFORM_EDITION' => $edition]));
	}
}
