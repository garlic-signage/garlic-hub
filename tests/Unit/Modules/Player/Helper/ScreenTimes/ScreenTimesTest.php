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

namespace Tests\Unit\Modules\Player\Helper\ScreenTimes;

use App\Modules\Player\Helper\ScreenTimes\ScreenTimes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class ScreenTimesTest extends TestCase
{
	/**
	 * @param array<int,list<array{string,string}>> $days
	 */
	private static function week(array $days): ScreenTimes
	{
		$stored = [];
		foreach ($days as $day => $periods)
			$stored[] = ['day' => $day, 'periods' => array_map(static fn(array $period): array => ['start' => $period[0], 'end' => $period[1]], $periods)];

		return ScreenTimes::fromStored($stored);
	}

	/**
	 * @return array<string,array{array<int,list<array{string,string}>>,list<string>,list<string>}>
	 */
	public static function weeks(): array
	{
		return [
			'office hours'              => [[0 => [['08:00', '12:00'], ['13:00', '18:00']]], ['+w1T08:00:00', '+w1T13:00:00'], ['+w1T12:00:00', '+w1T18:00:00']],
			'off at midnight'           => [[4 => [['20:00', '00:00']]], ['+w5T20:00:00'], ['+w6T00:00:00']],
			'on over midnight'          => [[4 => [['20:00', '00:00']], 5 => [['00:00', '02:00']]], ['+w5T20:00:00'], ['+w6T02:00:00']],
			'sunday midnight is monday' => [[6 => [['10:00', '00:00']]], ['+w7T10:00:00'], ['+w1T00:00:00']],
			'on over the end of the week' => [[0 => [['00:00', '01:00']], 6 => [['23:00', '00:00']]], ['+w7T23:00:00'], ['+w1T01:00:00']],
			'always on'                 => [array_fill(0, 7, [['00:00', '00:00']]), [], []],
			'nothing'                   => [[], [], []],
			'days without times'        => [[0 => [], 1 => []], [], []]
		];
	}

	/**
	 * @param array<int,list<array{string,string}>> $days
	 * @param list<string> $on
	 * @param list<string> $off
	 */
	#[Group('units')]
	#[DataProvider('weeks')]
	public function testTheScreenIsSwitchedAtTheEdgesOfThePeriods(array $days, array $on, array $off): void
	{
		static::assertSame(['on' => $on, 'off' => $off], self::week($days)->switchTimes());
	}

	#[Group('units')]
	public function testPeriodsAreSortedAndOnesWhichTouchAreOne(): void
	{
		$times = ScreenTimes::fromJson('[{"day":3,"periods":[{"start":"12:00","end":"15:00","title":"x"},{"start":"08:00","end":"12:00"},{"start":"09:00","end":"10:00"},{"start":"20:15","end":"00:00"}]},{"day":"1","periods":[{"start":"06:45","end":"07:00"}]}]');

		static::assertSame([
			['day' => 1, 'periods' => [['start' => '06:45', 'end' => '07:00']]],
			['day' => 3, 'periods' => [['start' => '08:00', 'end' => '15:00'], ['start' => '20:15', 'end' => '00:00']]]
		], $times?->toArray());
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function invalid(): array
	{
		return [
			'no json'         => ['{'],
			'a text'          => ['"x"'],
			'no list of days' => ['[1]'],
			'eighth day'      => ['[{"day":7,"periods":[]}]'],
			'no periods'      => ['[{"day":1}]'],
			'no period'       => ['[{"day":1,"periods":["x"]}]'],
			'no time'         => ['[{"day":1,"periods":[{"start":"08:00","end":"24:30"}]}]'],
			'markup'          => ['[{"day":1,"periods":[{"start":"08:00","end":"09:00\"/>"}]}]'],
			'end before start' => ['[{"day":1,"periods":[{"start":"10:00","end":"09:00"}]}]'],
			'empty period'    => ['[{"day":1,"periods":[{"start":"10:00","end":"10:00"}]}]']
		];
	}

	#[Group('units')]
	#[DataProvider('invalid')]
	public function testInvalidTimesAreRefused(string $json): void
	{
		static::assertNull(ScreenTimes::fromJson($json));
	}

	#[Group('units')]
	public function testStoredGarbageCountsAsNoTimes(): void
	{
		static::assertTrue(ScreenTimes::fromStored(['mo' => '8-18'])->isEmpty());
		static::assertTrue(ScreenTimes::fromStored([['day' => 0, 'periods' => []]])->isEmpty());
		static::assertFalse(self::week([0 => [['08:00', '09:00']]])->isEmpty());
	}
}
