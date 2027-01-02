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

namespace App\Modules\Player\Reports;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Whole days in the time zone of garlic-hub, from is included and to excluded.
 */
final readonly class ReportPeriod
{
	private const int DEFAULT_DAYS = 30;
	public const int MAX_DAYS      = 731;

	private function __construct(public DateTimeImmutable $from, public DateTimeImmutable $to) {}

	/**
	 * @param string $from  the first day (2026-12-01)
	 * @param string $until the last day, without valid days it is the last 30 days
	 */
	public static function of(string $from, string $until, DateTimeImmutable $now, int $maxDays = self::MAX_DAYS): self
	{
		$first = self::day($from, $now->getTimezone());
		$last  = self::day($until, $now->getTimezone());
		if ($first === null || $last === null || $first > $last)
		{
			$last  = $now->setTime(0, 0);
			$first = $last->modify('-' . (self::DEFAULT_DAYS - 1) . ' days');
		}

		$oldest = $last->modify('-' . ($maxDays - 1) . ' days');

		return new self(max($first, $oldest), $last->modify('+1 day'));
	}

	public function firstDay(): string
	{
		return $this->from->format('Y-m-d');
	}

	public function lastDay(): string
	{
		return $this->to->modify('-1 day')->format('Y-m-d');
	}

	public function timeZone(): string
	{
		return $this->from->getTimezone()->getName();
	}

	/**
	 * What a bar of the chart stands for: hour, day or month.
	 */
	public function resolution(): string
	{
		$days = (int) $this->from->diff($this->to)->days;

		return $days <= 1 ? 'hour' : ($days <= 92 ? 'day' : 'month');
	}

	/**
	 * Every hour, day or month: the sources leave out the ones without a play.
	 *
	 * @return array<string,string> the period as the sources call it => its label
	 */
	public function steps(): array
	{
		$resolution = $this->resolution();
		$steps      = [];
		$step       = $resolution === 'month' ? $this->from->modify('first day of this month') : $this->from;
		while ($step < $this->to)
		{
			$name         = $resolution === 'hour' ? $step->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:00:00\Z') : $step->format($resolution === 'day' ? 'Y-m-d' : 'Y-m');
			$steps[$name] = $resolution === 'hour' ? $step->format('H:i') : $name;
			// modify() leaves out the hour which comes twice at the end of the summer time
			$step         = $resolution === 'hour' ? $step->setTimestamp($step->getTimestamp() + 3600) : $step->modify('+1 ' . $resolution);
		}

		return $steps;
	}

	/**
	 * @return array<string,array{int,int}> label => start and end of the hours or days as timestamps
	 */
	public function intervals(): array
	{
		$unit      = $this->resolution() === 'hour' ? 'hour' : 'day';
		$intervals = [];
		for ($start = $this->from; $start < $this->to; $start = $end)
		{
			$end = $start->modify('+1 ' . $unit);
			// the hour which comes twice at the change of the clock is one bar
			$label             = $start->format($unit === 'hour' ? 'H:i' : 'Y-m-d');
			$intervals[$label] = [$intervals[$label][0] ?? $start->getTimestamp(), $end->getTimestamp()];
		}

		return $intervals;
	}

	private static function day(string $day, DateTimeZone $timeZone): ?DateTimeImmutable
	{
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, $timeZone);

		// it takes 2026-02-31, too
		return $date !== false && $date->format('Y-m-d') === $day ? $date : null;
	}
}
