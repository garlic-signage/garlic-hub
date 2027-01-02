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

namespace Tests\Integration\Modules\Player\Reports;

use App\Framework\Database\DuckDb;
use App\Framework\Exceptions\CoreException;
use App\Framework\System\ShellExecutor;
use App\Modules\Player\Reports\ContentFilter;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Reports\ReportStore;
use App\Modules\Player\Reports\ReportType;
use App\Modules\Player\Reports\Sources\DuckDbReportSource;
use DateTimeImmutable;
use DateTimeZone;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The queries with the real DuckDB and real Parquet files.
 */
#[Group('io')]
class DuckDbReportSourceTest extends TestCase
{
	private const string DUCKDB = '/usr/local/bin/duckdb';
	private const string ANNA   = '11111111-1111-4111-8111-111111111111';
	private const string BERND  = '22222222-2222-4222-8222-222222222222';
	private string $directory;

	protected function setUp(): void
	{
		parent::setUp();
		if (!is_executable(self::DUCKDB))
			self::markTestSkipped('DuckDB is needed.');

		$this->directory = sys_get_temp_dir() . '/garlic-hub-source-' . bin2hex(random_bytes(4));
		mkdir($this->directory . '/tmp', 0775, true);
	}

	protected function tearDown(): void
	{
		if (isset($this->directory))
			new Filesystem(new LocalFilesystemAdapter(dirname($this->directory)))->deleteDirectory(basename($this->directory));
		parent::tearDown();
	}

	private function source(string $program = self::DUCKDB): DuckDbReportSource
	{
		$duckDb = new DuckDb(new ShellExecutor(), $program, $this->directory . '/tmp');

		return new DuckDbReportSource($duckDb, new ReportStore($duckDb, $this->directory));
	}

	private function period(string $from, string $until, string $timeZone = 'UTC'): ReportPeriod
	{
		return ReportPeriod::of($from, $until, new DateTimeImmutable('2026-12-24 12:00:00', new DateTimeZone($timeZone)));
	}

	/**
	 * @param list<array<string,mixed>> $rows without a player they are the ones of Anna
	 * @throws CoreException
	 */
	private function write(ReportType $type, array $rows, string $day = '2026-12-24'): void
	{
		$file = $this->directory . '/tmp/rows.json';
		file_put_contents($file, implode("\n", array_map(static fn(array $row): string => json_encode($row + ['player_id' => self::ANNA], JSON_THROW_ON_ERROR), $rows)));
		$store = new ReportStore(new DuckDb(new ShellExecutor(), self::DUCKDB, $this->directory . '/tmp'), $this->directory);
		$store->write($type, $day . '-' . bin2hex(random_bytes(4)), $file);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function hour(string $contentId, string $hour, int $plays, string $uuid = self::ANNA): array
	{
		return ['player_id' => $uuid, 'content_id' => $contentId, 'hour' => $hour, 'plays' => $plays, 'duration_s' => $plays * 10];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function event(string $type, string $time): array
	{
		return ['event_time' => $time, 'event_type' => $type, 'event_source' => 'core', 'event_name' => 'name', 'metadata' => ['code' => '7']];
	}

	/**
	 * @throws CoreException
	 */
	private function writeConnects(int $refresh, string ...$times): void
	{
		$this->write(ReportType::CONNECT, array_map(static fn(string $time): array => ['connected_at' => $time, 'refresh' => $refresh], array_values($times)));
	}

	private function time(string $time): int
	{
		return new DateTimeImmutable($time . ' UTC')->getTimestamp();
	}

	/**
	 * @throws CoreException
	 */
	public function testWithoutAnyReportEverythingIsEmpty(): void
	{
		$source = $this->source();
		$period = $this->period('2026-12-23', '2026-12-24');

		static::assertSame(['total' => 0, 'items' => []], $source->findPlayLog(self::ANNA, $period, 10, 0));
		static::assertSame(['total' => 0, 'items' => []], $source->findEvents(self::ANNA, $period, '', 10, 0));
		static::assertSame([], $source->findPlays(self::ANNA, $period));
		static::assertSame([], $source->findSystemReports(self::ANNA, $period));
		static::assertSame([], [...$source->exportPlayLog(self::ANNA, $period)]);
		static::assertNull($source->findConnectGaps(self::ANNA, $period));
	}

	/**
	 * The days are the ones of the time zone: the 24th in Berlin starts at 23:00 UTC.
	 *
	 * @throws CoreException
	 */
	public function testThePlayLogHasThePlaysOfThePeriodTheNewestFirst(): void
	{
		$play = static fn(string $contentId, string $start, string $end): array => ['content_id' => $contentId, 'start_time' => $start, 'end_time' => $end];
		$this->write(ReportType::PLAYLOG, [
			$play('before', '2026-12-23 22:59:59', '2026-12-23 23:00:09'),
			$play('first', '2026-12-23 23:00:00', '2026-12-23 23:00:10'),
			$play('broken', '2026-12-24 09:00:00', '2026-12-24 08:00:00'),
			$play('last', '2026-12-24 22:59:59', '2026-12-24 23:00:04'),
			$play('after', '2026-12-24 23:00:00', '2026-12-24 23:00:10'),
			$play('other', '2026-12-24 09:00:00', '2026-12-24 09:00:10') + ['player_id' => self::BERND],
		]);
		$period = $this->period('2026-12-24', '2026-12-24', 'Europe/Berlin');
		$plays  = [
			['content_id' => 'last', 'start_time' => '2026-12-24T22:59:59Z', 'end_time' => '2026-12-24T23:00:04Z', 'duration_s' => 5],
			['content_id' => 'broken', 'start_time' => '2026-12-24T09:00:00Z', 'end_time' => '2026-12-24T08:00:00Z', 'duration_s' => 0],
			['content_id' => 'first', 'start_time' => '2026-12-23T23:00:00Z', 'end_time' => '2026-12-23T23:00:10Z', 'duration_s' => 10],
		];

		static::assertSame(['total' => 3, 'items' => [$plays[1]]], $this->source()->findPlayLog(self::ANNA, $period, 1, 1));
		static::assertSame($plays, [...$this->source()->exportPlayLog(self::ANNA, $period)]);
	}

	/**
	 * @throws CoreException
	 */
	public function testTheEventsStartWithTheSeverityTheNewestFirst(): void
	{
		$this->write(ReportType::EVENT, [
			$this->event('error', '2026-12-24 08:00:00'), $this->event('debug', '2026-12-24 11:00:00'),
			$this->event('fatal', '2026-12-24 10:00:00'), $this->event('warning', '2026-12-24 09:00:00'),
		]);
		$period = $this->period('2026-12-24', '2026-12-24');
		$event  = static fn(string $type, string $time): array => ['event_time' => '2026-12-24T' . $time . ':00Z', 'event_type' => $type, 'event_source' => 'core', 'event_name' => 'name', 'metadata' => ['code' => '7']];
		$events = [$event('fatal', '10:00'), $event('warning', '09:00'), $event('error', '08:00')];

		static::assertSame(['total' => 3, 'items' => [$events[1]]], $this->source()->findEvents(self::ANNA, $period, 'warning', 1, 1));
		static::assertSame($events, [...$this->source()->exportEvents(self::ANNA, $period, 'warning')]);
		static::assertSame(['debug', 'fatal', 'warning', 'error'], array_column($this->source()->findEvents(self::ANNA, $period, '', 10, 0)['items'], 'event_type'));
	}

	/**
	 * The page needs the oldest first, the export the newest. What the player does not tell is null.
	 *
	 * @throws CoreException
	 */
	public function testTheSystemReports(): void
	{
		$this->write(ReportType::SYSTEM, [
			['reported_at' => '2026-12-24 10:00:00', 'system_start' => '2026-12-24 07:00:00', 'time_zone' => 'UTC', 'hdmi_output' => 'on', 'disk_total' => 32000000000, 'disk_free' => 5, 'cpu_usage' => 31, 'cpu_temperature' => 50, 'memory_total' => 4, 'memory_used' => 3],
			['reported_at' => '2026-12-24 09:00:00', 'system_start' => '2026-12-24 07:00:00', 'time_zone' => 'UTC', 'hdmi_output' => 'off'],
		]);
		$period = $this->period('2026-12-24', '2026-12-24');
		$old    = ['reported_at' => '2026-12-24T09:00:00Z', 'system_start' => '2026-12-24T07:00:00Z', 'time_zone' => 'UTC', 'hdmi_output' => 'off', 'disk_total' => null, 'disk_free' => null, 'cpu_usage' => null, 'cpu_temperature' => null, 'memory_total' => null, 'memory_used' => null];
		$new    = ['reported_at' => '2026-12-24T10:00:00Z', 'system_start' => '2026-12-24T07:00:00Z', 'time_zone' => 'UTC', 'hdmi_output' => 'on', 'disk_total' => 32000000000, 'disk_free' => 5, 'cpu_usage' => 31, 'cpu_temperature' => 50, 'memory_total' => 4, 'memory_used' => 3];

		static::assertSame([$old, $new], $this->source()->findSystemReports(self::ANNA, $period));
		static::assertSame([$new, $old], [...$this->source()->exportSystemReports(self::ANNA, $period)]);
	}

	/**
	 * @throws CoreException
	 */
	public function testThePlaysAreCountedPerHourDayAndMonthOfTheTimeZone(): void
	{
		$this->write(ReportType::PLAYLOG_HOURLY, [
			$this->hour('a', '2026-11-30 22:00:00', 1), $this->hour('a', '2026-11-30 23:00:00', 2),
			$this->hour('b', '2026-12-24 09:00:00', 4), $this->hour('a', '2026-12-24 09:00:00', 8),
		]);
		$source = $this->source();
		$plays  = function (string $from, string $until) use ($source): array
		{
			$periods = $source->findPlaysPerPeriod(self::ANNA, $this->period($from, $until, 'Europe/Berlin'));
			ksort($periods);

			return $periods;
		};

		static::assertSame(['2026-12-24T09:00:00Z' => 12], $plays('2026-12-24', '2026-12-24'));
		static::assertSame(['2026-11-30' => 1, '2026-12-01' => 2, '2026-12-24' => 12], $plays('2026-11-30', '2026-12-24'));
		static::assertSame(['2026-11' => 1, '2026-12' => 14], $plays('2026-01-01', '2026-12-24'));
		static::assertSame(
			[['content_id' => 'a', 'plays' => 10, 'duration_s' => 100], ['content_id' => 'b', 'plays' => 4, 'duration_s' => 40]],
			$source->findPlays(self::ANNA, $this->period('2026-12-01', '2026-12-24', 'Europe/Berlin'))
		);
	}

	/**
	 * The content is <playlist>-<checksum>: playlist 1 is not playlist 11.
	 *
	 * @throws CoreException
	 */
	public function testThePlaysOfAGroupAreTheOnesOfThePlaylistsOrTheFile(): void
	{
		$this->write(ReportType::PLAYLOG_HOURLY, [
			$this->hour('1-aaa', '2026-12-24 09:00:00', 1), $this->hour('1-aaa', '2026-12-24 10:00:00', 2, self::BERND),
			$this->hour('2-aaa', '2026-12-24 09:00:00', 4), $this->hour('11-bbb', '2026-12-24 09:00:00', 8),
			$this->hour('1-aaa', '2026-12-24 09:00:00', 16, '33333333-3333-4333-8333-333333333333'),
		]);
		$source = $this->source();
		$uuids  = [self::ANNA, self::BERND];
		$period = $this->period('2026-12-24', '2026-12-24');

		static::assertSame(
			[['content_id' => '2-aaa', 'plays' => 4, 'duration_s' => 40], ['content_id' => '1-aaa', 'plays' => 3, 'duration_s' => 30]],
			$source->findGroupPlays($uuids, ContentFilter::ofPlaylists([1, 2]), $period)
		);
		static::assertSame(
			[['player_id' => self::ANNA, 'plays' => 5, 'duration_s' => 50], ['player_id' => self::BERND, 'plays' => 2, 'duration_s' => 20]],
			$source->findGroupPlaysPerPlayer($uuids, ContentFilter::ofFile('aaa'), $period)
		);
		static::assertEquals(
			['2026-12-24T09:00:00Z' => 1, '2026-12-24T10:00:00Z' => 2],
			$source->findGroupPlaysPerPeriod($uuids, ContentFilter::ofPlaylists([1]), $period)
		);
	}

	/**
	 * Away for two refreshes is no gap, neither at the start nor later.
	 *
	 * @throws CoreException
	 */
	public function testOnlyALongerAbsenceIsAGap(): void
	{
		$this->writeConnects(900, '2026-12-24 08:00:00', '2026-12-24 08:30:00', '2026-12-24 09:00:00', '2026-12-24 09:30:01', '2026-12-24 09:45:00');

		static::assertSame([
			'first' => $this->time('2026-12-24 08:00:00'), 'last' => $this->time('2026-12-24 09:45:00'), 'last_refresh' => 900,
			'gaps'  => [['from' => $this->time('2026-12-24 09:00:00'), 'until' => $this->time('2026-12-24 09:30:01')]]
		], $this->source()->findConnectGaps(self::ANNA, $this->period('2026-12-24', '2026-12-24')));
	}

	/**
	 * The last connect before the period can be long ago: the gap starts there, also when the player comes back with
	 * the first second of the period.
	 *
	 * @throws CoreException
	 */
	public function testAGapStartsWithTheLastConnectBeforeThePeriod(): void
	{
		$this->writeConnects(60, '2026-12-01 08:00:00', '2026-12-02 08:00:00', '2026-12-24 00:00:00', '2026-12-24 00:01:00');

		static::assertSame([
			'first' => $this->time('2026-12-02 08:00:00'), 'last' => $this->time('2026-12-24 00:01:00'), 'last_refresh' => 60,
			'gaps'  => [['from' => $this->time('2026-12-02 08:00:00'), 'until' => $this->time('2026-12-24 00:00:00')]]
		], $this->source()->findConnectGaps(self::ANNA, $this->period('2026-12-24', '2026-12-24')));
	}

	/**
	 * @throws CoreException
	 */
	public function testAPlayerWhichWasThereTheDayBeforeNeedsNoOlderConnect(): void
	{
		$this->writeConnects(60, '2026-12-01 08:00:00', '2026-12-23 23:59:30', '2026-12-24 00:00:30');

		static::assertSame(
			['first' => $this->time('2026-12-23 23:59:30'), 'last' => $this->time('2026-12-24 00:00:30'), 'last_refresh' => 60, 'gaps' => []],
			$this->source()->findConnectGaps(self::ANNA, $this->period('2026-12-24', '2026-12-24'))
		);
	}

	/**
	 * @throws CoreException
	 */
	public function testAPlayerWhichDidNotComeBackHasItsLastConnect(): void
	{
		$this->writeConnects(60, '2026-12-01 08:00:00');
		$last = $this->time('2026-12-01 08:00:00');

		static::assertSame(['first' => $last, 'last' => $last, 'last_refresh' => 60, 'gaps' => []], $this->source()->findConnectGaps(self::ANNA, $this->period('2026-12-24', '2026-12-24')));
	}

	/**
	 * The files of a day are merged while the query runs: the second try has the new names.
	 *
	 * @throws CoreException
	 */
	public function testAQueryWhichFailsIsAskedAgain(): void
	{
		$this->write(ReportType::PLAYLOG_HOURLY, [$this->hour('a', '2026-12-24 09:00:00', 1)]);
		$program = $this->directory . '/fails-once';
		file_put_contents($program, "#!/bin/sh\n[ -e \"$0.done\" ] && exec " . self::DUCKDB . " \"$@\"\ntouch \"$0.done\"\nexit 1\n");
		chmod($program, 0755);

		static::assertCount(1, $this->source($program)->findPlays(self::ANNA, $this->period('2026-12-24', '2026-12-24')));
	}

	/**
	 * @throws CoreException
	 */
	public function testAQueryWhichFailsTwiceIsAnError(): void
	{
		$this->write(ReportType::PLAYLOG_HOURLY, [$this->hour('a', '2026-12-24 09:00:00', 1)]);

		$this->expectException(CoreException::class);
		$this->source('/no/duckdb')->findPlays(self::ANNA, $this->period('2026-12-24', '2026-12-24'));
	}
}
