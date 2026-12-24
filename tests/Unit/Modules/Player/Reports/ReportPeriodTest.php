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

namespace Tests\Unit\Modules\Player\Reports;

use App\Modules\Player\Reports\ReportPeriod;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('units')]
class ReportPeriodTest extends TestCase
{
	private function period(string $from, string $until): ReportPeriod
	{
		return ReportPeriod::of($from, $until, new DateTimeImmutable('2026-12-24 12:00:00', new DateTimeZone('Europe/Berlin')));
	}

	/**
	 * @return array<string,array{string,string,string,string}>
	 */
	public static function days(): array
	{
		return [
			'both days count'     => ['2026-12-01', '2026-12-03', '2026-12-01', '2026-12-03'],
			'nothing'             => ['', '', '2026-11-25', '2026-12-24'],
			'no day'              => ['2026-02-31', '2026-03-05', '2026-11-25', '2026-12-24'],
			'the wrong way round' => ['2026-12-03', '2026-12-01', '2026-11-25', '2026-12-24'],
			'too long'            => ['2020-01-01', '2026-12-24', '2024-12-24', '2026-12-24'],
		];
	}

	#[DataProvider('days')]
	public function testThePeriodHasWholeDays(string $from, string $until, string $firstDay, string $lastDay): void
	{
		$period = $this->period($from, $until);

		static::assertSame([$firstDay, $lastDay], [$period->firstDay(), $period->lastDay()]);
		static::assertSame('00:00:00', $period->to->format('H:i:s'));
		static::assertSame('Europe/Berlin', $period->timeZone());
	}

	public function testTheStepsHaveTheNamesOfTheSources(): void
	{
		$hours = $this->period('2026-12-24', '2026-12-24')->steps();
		static::assertCount(24, $hours);
		static::assertSame(['2026-12-23T23:00:00Z', '00:00'], [array_key_first($hours), reset($hours)]);

		static::assertSame(['2026-10-24', '2026-10-25', '2026-10-26'], array_keys($this->period('2026-10-24', '2026-10-26')->steps()), 'A day with 25 hours is one day.');
		static::assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05'], array_keys($this->period('2026-01-31', '2026-05-05')->steps()));
	}
}
