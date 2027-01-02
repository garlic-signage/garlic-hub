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
use App\Modules\Player\Reports\ReportIngestService;
use App\Modules\Player\Reports\ReportParser;
use App\Modules\Player\Reports\ReportStore;
use App\Modules\Player\Reports\ReportType;
use App\Modules\Player\Repositories\PlayerInventoryRepository;
use App\Modules\Player\Repositories\PlayerRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use JsonException;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Tests\Integration\Support\RepositoryTestCase;

/**
 * From the files of the players to the Parquet files, with the real DuckDB.
 */
#[Group('db')]
class ReportIngestServiceTest extends RepositoryTestCase
{
	private const string DUCKDB = '/usr/local/bin/duckdb';
	private const string UUID   = '11111111-1111-4111-8111-111111111111';
	private string $directory;
	private DateTimeImmutable $now;

	protected function setUp(): void
	{
		parent::setUp();
		if (!is_executable(self::DUCKDB))
			self::markTestSkipped('DuckDB is needed.');

		$this->loadFixture('player/playlists.sql');
		$this->loadFixture('player/players.sql');
		$this->connection->update('player', ['uuid' => self::UUID], ['player_id' => 1]);

		// a quote in the path must not break the SQL
		$this->directory = sys_get_temp_dir() . "/hub's reports " . bin2hex(random_bytes(4));
		$this->now       = new DateTimeImmutable('2026-12-24 12:00:00 UTC');
		mkdir($this->directory . '/inbox', 0775, true);
	}

	protected function tearDown(): void
	{
		if (isset($this->directory))
			new Filesystem(new LocalFilesystemAdapter(dirname($this->directory)))->deleteDirectory(basename($this->directory));
		parent::tearDown();
	}

	/**
	 * @param array<string,int> $retentionDays
	 */
	private function service(string $program = self::DUCKDB, array $retentionDays = ['playlog' => 730, 'playlog_hourly' => 730, 'event' => 90, 'system' => 180, 'task_execution' => 180]): ReportIngestService
	{
		$store = new ReportStore(new DuckDb(new ShellExecutor(), $program, $this->directory . '/reports/tmp'), $this->directory . '/reports');

		return new ReportIngestService(
			new PlayerRepository($this->connection), new PlayerInventoryRepository($this->connection), new ReportParser(), $store,
			$this->directory . '/inbox', $this->directory . '/reports',
			$retentionDays, new NullLogger()
		);
	}

	private function put(string $fileName, string $content, string $uuid = self::UUID): void
	{
		file_put_contents($this->directory . '/inbox/' . $fileName, '<report><date>2026-12-24T10:00:00Z</date><player id="' . $uuid . '">' . $content . '</player></report>');
	}

	private function playlog(string $contentId): string
	{
		return '<contentPlayLog><contentPlayed><contentId>' . $contentId . '</contentId><startTime>2026-12-24T09:00:00Z</startTime><endTime>2026-12-24T09:00:10Z</endTime></contentPlayed></contentPlayLog>';
	}

	/**
	 * @return list<array<string,mixed>>
	 * @throws JsonException
	 */
	private function query(string $type, string $order): array
	{
		$sql    = 'SELECT * FROM read_parquet(' . DuckDb::quote($this->directory . '/reports/' . $type . '/*/*.parquet') . ') ORDER BY ' . $order;
		$result = json_decode((string) shell_exec(self::DUCKDB . ' -init /dev/null -json -c ' . escapeshellarg($sql)), true, 512, JSON_THROW_ON_ERROR);

		return is_array($result) ? array_values(array_filter($result, is_array(...))) : [];
	}

	/**
	 * @return list<string>
	 */
	private function files(string $pattern): array
	{
		return array_map(basename(...), glob(str_replace(['[', ']'], '?', $this->directory) . '/' . $pattern) ?: []);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testAllReportsAreTakenIn(): void
	{
		$this->put('playlog-a1.xml', $this->playlog("it's"));
		$this->put('playlog-a2.xml', $this->playlog('2'));
		$this->put('event-a1.xml', '<playerEventLog><event><eventType>INFO</eventType><eventTime>2026-12-24T09:00:00Z</eventTime><eventSource>core</eventSource><eventName>start</eventName><metadata><meta name="version" content="1"/></metadata></event></playerEventLog>');
		$this->put('system-' . self::UUID . '.xml', '<systemInfo><systemStartTime>2026-12-24T08:00:00Z</systemStartTime><systemTimeZone>UTC</systemTimeZone><cpuUsage>31%</cpuUsage></systemInfo>');
		$this->put('inventory-' . self::UUID . '.xml', '<contentDirectory><objectInfo><object id="1"><resourceURI>http://hub/delivery.php/' . str_repeat('a', 64) . '.jpg</resourceURI><state>COMPLETE</state><contentLength>100</contentLength></object></objectInfo></contentDirectory>');

		$this->service()->ingest($this->now);

		static::assertSame(['2', "it's"], array_column($this->query('playlog', 'content_id'), 'content_id'));
		static::assertCount(1, $this->files('reports/playlog/2026-12-24/*.parquet'));
		static::assertSame([['version' => '1']], array_column($this->query('event', 'event_time'), 'metadata'));
		static::assertSame([31], array_column($this->query('system', 'reported_at'), 'cpu_usage'));
		static::assertSame(str_repeat('a', 64), new PlayerInventoryRepository($this->connection)->findByPlayer(1)[0]['checksum']);

		// only the system report stays, for the state of the player
		static::assertSame([], $this->files('inbox/*'));
		static::assertSame([], $this->files('reports/batches/*'));
		static::assertSame([], $this->files('reports/tmp/*'));
		static::assertSame(['system-' . self::UUID . '.xml'], $this->files('reports/current/*'));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testABrokenFileAndAnUnknownPlayerDoNotStopTheOthers(): void
	{
		$this->put('playlog-broken.xml', substr($this->playlog('9'), 0, -17) . '<contentPlayed/>');
		$this->put('playlog-good.xml', $this->playlog('1'));
		$this->put('playlog-unknown.xml', $this->playlog('8'), '99999999-9999-4999-8999-999999999999');

		$this->service()->ingest($this->now);

		static::assertSame(['1'], array_column($this->query('playlog', 'content_id'), 'content_id'));
		static::assertSame(['playlog-broken.xml'], $this->files('reports/failed/*'));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testOnlyNewExecutionsArePartOfTheHistory(): void
	{
		$task = static fn(string $id, string $state): string => '<task id="' . $id . '"><lastUpdateTime>2026-12-24T09:00:00Z</lastUpdateTime><state>' . $state . '</state></task>';

		foreach ([$task('1', 'STARTED'), $task('1', 'STARTED'), $task('1', 'COMPLETED') . $task('2', 'STARTED')] as $tasks)
		{
			$this->put('task_execution-' . self::UUID . '.xml', '<taskState>' . $tasks . '</taskState>');
			$this->service()->ingest($this->now);
		}

		static::assertSame(['completed', 'started', 'started'], array_column($this->query('task_execution', 'state, task_id'), 'state'));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testAFailedRunIsFinishedByTheNextOne(): void
	{
		$this->put('playlog-a1.xml', $this->playlog('1'));
		try
		{
			$this->service('/no/duckdb')->ingest($this->now);
			static::fail('DuckDB is missing.');
		}
		catch (CoreException)
		{
			static::assertCount(1, $this->files('reports/batches/*'));
		}

		$this->service()->ingest($this->now);
		$this->service()->ingest($this->now);

		static::assertCount(1, $this->query('playlog', 'content_id'));
		static::assertSame([], $this->files('reports/batches/*'));
	}

	/**
	 * The history was written, but the files were not deleted yet.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testABatchIsNotWrittenTwice(): void
	{
		$this->put('playlog-a1.xml', $this->playlog('1'));
		$this->service()->ingest($this->now);
		$batch = basename($this->files('reports/playlog/2026-12-24/*')[0], '.parquet');
		mkdir($this->directory . '/reports/batches/' . $batch, 0775, true);
		$this->put('playlog-a1.xml', $this->playlog('1'));
		rename($this->directory . '/inbox/playlog-a1.xml', $this->directory . '/reports/batches/' . $batch . '/playlog-a1.xml');

		$this->service()->ingest($this->now);

		static::assertCount(1, $this->query('playlog', 'content_id'));
		static::assertSame([], $this->files('reports/batches/*'));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testCleanUpMergesTheDaysAndDeletesTheOldOnes(): void
	{
		foreach (['2024-01-01', '2026-12-22', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-24'] as $number => $day)
		{
			$this->put('playlog-a1.xml', $this->playlog((string) $number));
			$this->service()->ingest(new DateTimeImmutable($day . ' 08:00:00 UTC'));
		}

		$this->service()->cleanUp($this->now);
		$this->service()->cleanUp($this->now);

		static::assertSame(['1', '2', '3', '4', '5'], array_column($this->query('playlog', 'content_id'), 'content_id'));
		static::assertSame(['2026-12-22', '2026-12-23', '2026-12-24'], $this->files('reports/playlog/*'));
		static::assertSame(['2026-12-22.parquet'], $this->files('reports/playlog/2026-12-22/*'));
		static::assertCount(2, $this->files('reports/playlog/2026-12-24/*'));
		static::assertSame([], $this->files('reports/tmp/*'));
	}

	private function plays(string ...$startAndEnd): string
	{
		$plays = '';
		foreach ($startAndEnd as $times)
			$plays .= vsprintf('<contentPlayed><contentId>a</contentId><startTime>2026-12-%sZ</startTime><endTime>2026-12-%sZ</endTime></contentPlayed>', explode(' ', $times));

		return '<contentPlayLog>' . $plays . '</contentPlayLog>';
	}

	/**
	 * @return list<array{string,int,int}> hour, plays, seconds
	 * @throws JsonException
	 */
	private function hours(): array
	{
		$hours = [];
		foreach ($this->query('playlog_hourly', 'hour, plays') as $row)
			$hours[] = [is_string($row['hour']) ? substr($row['hour'], 5, 8) : '', is_int($row['plays']) ? $row['plays'] : 0, is_int($row['duration_s']) ? $row['duration_s'] : 0];

		return $hours;
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testThePlaysAreCountedPerHourAndOnlyOnce(): void
	{
		$yesterday = new DateTimeImmutable('2026-12-23 12:00:00 UTC');
		// a play belongs to the hour it started in, one which ends before its start has no duration
		$this->put('playlog-a1.xml', $this->plays('23T09:00:00 23T09:00:10', '23T09:59:50 23T10:00:10', '23T10:00:10 23T10:00:00'));
		$this->service()->ingest($yesterday);
		$this->put('playlog-a2.xml', $this->plays('23T09:30:00 23T09:30:05'));
		$this->service()->ingest($yesterday);
		$this->service()->ingest($yesterday);
		static::assertSame([['12-23 09', 1, 5], ['12-23 09', 2, 30], ['12-23 10', 1, 0]], $this->hours());

		$this->service()->cleanUp($this->now);
		$this->service()->ingest($this->now);
		$this->service()->cleanUp($this->now);
		static::assertSame([['12-23 09', 3, 35], ['12-23 10', 1, 0]], $this->hours());
		static::assertSame(['2026-12-23.parquet'], $this->files('reports/playlog_hourly/2026-12-23/*'));
		static::assertSame(['2026-12-23.parquet'], $this->files('reports/playlog/2026-12-23/*'));
	}

	/**
	 * From the time before there were the hours: merged days and single files, without a new report.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testAnExistingPlayLogIsCounted(): void
	{
		foreach (['2026-12-22', '2026-12-22', '2026-12-24', '2026-12-24'] as $day)
		{
			$this->put('playlog-a1.xml', $this->plays('22T09:00:00 22T09:00:10'));
			$this->service()->ingest(new DateTimeImmutable($day . ' 08:00:00 UTC'));
		}
		$this->service()->cleanUp($this->now);
		new Filesystem(new LocalFilesystemAdapter($this->directory . '/reports'))->deleteDirectory('playlog_hourly');

		$this->service()->ingest($this->now);
		$this->service()->ingest($this->now);

		static::assertSame([['12-22 09', 1, 10], ['12-22 09', 1, 10], ['12-22 09', 2, 20]], $this->hours());
	}

	/**
	 * The hours of the day are merged, its play log is not: the files must not be counted again.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testAMergeWhichStoppedAfterTheHoursCountsNothingTwice(): void
	{
		foreach ([1, 2] as $number)
		{
			$this->put('playlog-a' . $number . '.xml', $this->plays('22T09:00:00 22T09:00:10'));
			$this->service()->ingest(new DateTimeImmutable('2026-12-22 08:00:00 UTC'));
		}
		$store = new ReportStore(new DuckDb(new ShellExecutor(), self::DUCKDB, $this->directory . '/reports/tmp'), $this->directory . '/reports');
		$store->compact(ReportType::PLAYLOG_HOURLY, '2026-12-24', []);
		static::assertCount(2, $this->files('reports/playlog/2026-12-22/*'));

		$this->service()->ingest($this->now);
		$this->service()->cleanUp($this->now);

		static::assertSame([['12-22 09', 2, 20]], $this->hours());
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testAnInterruptedMergeIsRepaired(): void
	{
		$this->put('playlog-a1.xml', $this->playlog('1'));
		$this->service()->ingest($this->now);
		rename($this->directory . '/reports/playlog/2026-12-24', $this->directory . '/reports/tmp/old-playlog-2026-12-24');

		$this->service()->cleanUp($this->now);

		static::assertCount(1, $this->query('playlog', 'content_id'));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testTheSystemReportOfADeletedPlayerIsRemoved(): void
	{
		$this->put('system-' . self::UUID . '.xml', '<systemInfo><systemStartTime>2026-12-24T08:00:00Z</systemStartTime><timeZone>UTC</timeZone></systemInfo>');
		$this->service()->ingest($this->now);
		$this->service()->cleanUp($this->now);
		static::assertCount(1, $this->files('reports/current/*'));

		$this->connection->delete('player', ['player_id' => 1]);
		$this->service()->cleanUp($this->now);

		static::assertSame([], $this->files('reports/current/*'));
	}

	/**
	 * The interrupted batch and the new files are taken in by the same run. The day of a batch is the one in UTC.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testAnInterruptedBatchDoesNotStopTheNewFiles(): void
	{
		$interrupted = $this->directory . '/reports/batches/2026-12-23-100000-aaaaaaaa';
		mkdir($interrupted, 0775, true);
		$this->put('playlog-a1.xml', $this->playlog('1'));
		rename($this->directory . '/inbox/playlog-a1.xml', $interrupted . '/playlog-a1.xml');
		touch($interrupted . '/event.json');
		$this->put('playlog-a2.xml', $this->playlog('2'));

		$this->service()->ingest(new DateTimeImmutable('2026-12-25 00:30:00 Europe/Berlin'));

		static::assertSame(['1', '2'], array_column($this->query('playlog', 'content_id'), 'content_id'));
		static::assertSame(['2026-12-23-100000-aaaaaaaa.parquet'], $this->files('reports/playlog/2026-12-23/*'));
		static::assertMatchesRegularExpression('/^2026-12-24-233000-[0-9a-f]{8}\.parquet$/D', implode('|', $this->files('reports/playlog/2026-12-24/*')));
		static::assertSame([], $this->files('reports/batches/*'));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testAFailedRunKeepsOnlyTheReports(): void
	{
		$this->put('playlog-a1.xml', $this->playlog('1'));
		try
		{
			$this->service('/no/duckdb')->ingest($this->now);
			static::fail('DuckDB is missing.');
		}
		catch (CoreException)
		{
			static::assertSame(['playlog-a1.xml'], $this->files('reports/batches/*/*'));
		}
	}

	/**
	 * The id is compared with the whole last report, also when it has no plain letters. Without a new execution there
	 * is no new file.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testTheSameExecutionsAreNotWrittenAgain(): void
	{
		$task = static fn(string $id): string => '<task id="' . $id . '"><lastUpdateTime>2026-12-24T09:00:00Z</lastUpdateTime><state>STARTED</state></task>';
		foreach ([1, 2] as $ignored)
		{
			$this->put('task_execution-' . self::UUID . '.xml', '<taskState>' . $task('1') . $task('ä/2') . '</taskState>');
			$this->service()->ingest($this->now);
		}

		static::assertSame(['1', 'ä/2'], array_column($this->query('task_execution', 'task_id'), 'task_id'));
		static::assertCount(1, $this->files('reports/task_execution/*/*'));
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function provideIdsWhichAreNoFileName(): array
	{
		return ['starts with a path' => ['../anna'], 'ends with a path' => ['anna/..']];
	}

	/**
	 * The id comes from the player and becomes a part of the file name.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	#[DataProvider('provideIdsWhichAreNoFileName')]
	public function testAnIdWhichIsNoFileNameIsRefused(string $uuid): void
	{
		$this->connection->update('player', ['uuid' => $uuid], ['player_id' => 1]);
		$this->put('system-a1.xml', '<systemInfo><systemStartTime>2026-12-24T08:00:00Z</systemStartTime><systemTimeZone>UTC</systemTimeZone><cpuUsage>31%</cpuUsage></systemInfo>', $uuid);

		$this->service()->ingest($this->now);

		static::assertSame([], [...$this->files('inbox/*'), ...$this->files('reports/batches/*'), ...$this->files('reports/current/*'), ...$this->files('reports/failed/*'), ...$this->files('reports/system/*')]);
	}

	/**
	 * A day is not merged while a batch of it is not finished, neither one of the reports nor one of the connects.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testADayWithAnUnfinishedBatchIsNotMerged(): void
	{
		foreach (['2026-12-20', '2026-12-21', '2026-12-22', '2026-12-20', '2026-12-21', '2026-12-22'] as $number => $day)
		{
			$this->put('playlog-a1.xml', $this->playlog((string) $number));
			$this->service()->ingest(new DateTimeImmutable($day . ' 08:00:00 UTC'));
		}
		mkdir($this->directory . '/reports/batches/2026-12-20-100000-aaaaaaaa');
		mkdir($this->directory . '/reports/connects/2026-12-21-100000-aaaaaaaa', 0775, true);

		$this->service()->cleanUp($this->now);

		static::assertCount(2, $this->files('reports/playlog/2026-12-20/*'));
		static::assertCount(2, $this->files('reports/playlog/2026-12-21/*'));
		static::assertSame(['2026-12-22.parquet'], $this->files('reports/playlog/2026-12-22/*'));
	}

	/**
	 * The run stopped before the plays were counted: the merged file must not be counted again.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function testCleanUpCountsThePlaysBeforeTheMerge(): void
	{
		foreach ([1, 2] as $ignored)
		{
			$this->put('playlog-a1.xml', $this->plays('22T09:00:00 22T09:00:10'));
			$this->service()->ingest(new DateTimeImmutable('2026-12-22 08:00:00 UTC'));
		}
		unlink($this->directory . '/reports/playlog_hourly/2026-12-22/' . $this->files('reports/playlog_hourly/2026-12-22/*')[1]);

		$this->service()->cleanUp($this->now);
		$this->service()->ingest($this->now);

		static::assertSame([['12-22 09', 2, 20]], $this->hours());
	}

	/**
	 * At least yesterday is kept, also with 0 days or without a setting.
	 *
	 * @throws CoreException
	 * @throws Exception
	 */
	public function testYesterdayIsAlwaysKept(): void
	{
		foreach (['event', 'system', 'connect'] as $type)
		{
			foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'] as $day)
				mkdir($this->directory . '/reports/' . $type . '/' . $day, 0775, true);
		}

		$this->service(retentionDays: ['event' => 0, 'system' => 2])->cleanUp(new DateTimeImmutable('2026-12-25 00:30:00 Europe/Berlin'));

		static::assertSame(['2026-12-23', '2026-12-24'], $this->files('reports/event/*'));
		static::assertSame(['2026-12-22', '2026-12-23', '2026-12-24'], $this->files('reports/system/*'));
		static::assertSame(['2026-12-23', '2026-12-24'], $this->files('reports/connect/*'));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 */
	public function testBrokenReportsAreKeptForAWeek(): void
	{
		mkdir($this->directory . '/reports/failed', 0775, true);
		$weekAgo = $this->now->modify('-7 days')->getTimestamp();
		touch($this->directory . '/reports/failed/playlog-old.xml', $weekAgo - 1);
		touch($this->directory . '/reports/failed/playlog-week.xml', $weekAgo);

		$this->service()->cleanUp($this->now);

		static::assertSame(['playlog-week.xml'], $this->files('reports/failed/*'));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 */
	public function testTheInventoryOfADeletedPlayerIsRemoved(): void
	{
		$inventory = new PlayerInventoryRepository($this->connection);
		foreach ([1, 2] as $playerId)
			$inventory->replace($playerId, [['resource_uri' => 'a', 'state' => 'COMPLETE', 'file_size' => 1, 'transferred_size' => 1, 'last_modified' => null]]);
		$this->connection->delete('player', ['player_id' => 1]);

		$this->service()->cleanUp($this->now);

		static::assertSame([0, 1], [count($inventory->findByPlayer(1)), count($inventory->findByPlayer(2))]);
	}
}
