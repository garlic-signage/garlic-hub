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

namespace App\Modules\Player\Helper\ScreenTimes;

/**
 * When the screen of a player is on: periods in the minutes of a week, which starts on Monday. Periods which touch or
 * overlap are one.
 */
final readonly class ScreenTimes
{
	private const int DAY  = 1440;
	private const int WEEK = 7 * self::DAY;

	/**
	 * @param array<int,list<array{int,int}>> $days the day from 0 (Monday) => sorted periods in minutes of the day
	 */
	private function __construct(private array $days) {}

	/**
	 * @return self|null null when it is not what the page sends
	 */
	public static function fromJson(string $json): ?self
	{
		$values = json_decode($json, true);

		return is_array($values) ? self::parse($values) : null;
	}

	/**
	 * @param array<int|string,mixed> $stored
	 */
	public static function fromStored(array $stored): self
	{
		return self::parse($stored) ?? new self([]);
	}

	public function isEmpty(): bool
	{
		return $this->days === [];
	}

	/**
	 * The format of the database: midnight at the end is 00:00.
	 *
	 * @return list<array{day:int, periods:list<array{start:string, end:string}>}>
	 */
	public function toArray(): array
	{
		$result = [];
		foreach ($this->days as $day => $periods)
			$result[] = ['day' => $day, 'periods' => array_map(static fn(array $period): array => ['start' => self::format($period[0]), 'end' => self::format($period[1])], $periods)];

		return $result;
	}

	/**
	 * When the screen goes on and off, as weekday and time of a wallclock: +w1T08:00:00 is Monday. A period until midnight
	 * goes on with the one of the next day, else the screen goes off at 0:00 of the next day.
	 *
	 * @return array{on:list<string>, off:list<string>} empty when the screen is always on or has no times
	 */
	public function switchTimes(): array
	{
		$periods = [];
		foreach ($this->days as $day => $dayPeriods)
			foreach ($dayPeriods as [$start, $end])
				$periods[] = [$day * self::DAY + $start, $day * self::DAY + $end];

		$starts = array_column($periods, 0);
		$ends   = array_map(static fn(int $end): int => $end % self::WEEK, array_column($periods, 1));
		$on     = array_values(array_diff($starts, $ends));
		$off    = array_values(array_diff($ends, $starts));
		sort($off);

		return ['on' => array_map(self::wallclock(...), $on), 'off' => array_map(self::wallclock(...), $off)];
	}

	/**
	 * @param array<int|string,mixed> $values
	 */
	private static function parse(array $values): ?self
	{
		$days = [];
		foreach ($values as $value)
		{
			$day = is_array($value) ? filter_var($value['day'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 6]]) : false;
			if (!is_array($value) || $day === false || !is_array($value['periods'] ?? null))
				return null;

			foreach ($value['periods'] as $period)
			{
				$start = is_array($period) ? self::minutes($period['start'] ?? null) : null;
				$end   = is_array($period) ? self::minutes($period['end'] ?? null) : null;
				if ($start === null || $end === null)
					return null;

				$end = $end === 0 ? self::DAY : $end;
				if ($end <= $start)
					return null;

				$days[$day][] = [$start, $end];
			}
		}
		ksort($days);

		return new self(array_map(self::merge(...), $days));
	}

	/**
	 * @param non-empty-list<array{int,int}> $periods
	 * @return list<array{int,int}>
	 */
	private static function merge(array $periods): array
	{
		sort($periods);
		$merged = [];
		foreach ($periods as [$start, $end])
		{
			$last = array_key_last($merged);
			if ($last !== null && $start <= $merged[$last][1])
				$merged[$last] = [$merged[$last][0], max($merged[$last][1], $end)];
			else
				$merged[] = [$start, $end];
		}

		return array_values($merged);
	}

	private static function minutes(mixed $time): ?int
	{
		return is_string($time) && preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/D', $time, $matches) === 1 ? (int) $matches[1] * 60 + (int) $matches[2] : null;
	}

	private static function format(int $minutes): string
	{
		return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
	}

	private static function wallclock(int $minutes): string
	{
		return '+w' . (intdiv($minutes, self::DAY) + 1) . 'T' . self::format($minutes % self::DAY) . ':00';
	}
}
