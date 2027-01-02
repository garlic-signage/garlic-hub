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
use App\Modules\Player\Reports\ReportStore;
use App\Modules\Player\Reports\ReportType;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The Parquet files of the history with the real DuckDB. The way from the files of the players is in
 * ReportIngestServiceTest.
 */
#[Group('io')]
class ReportStoreTest extends TestCase
{
	private const string DUCKDB = '/usr/local/bin/duckdb';
	private string $directory;
	private DuckDb $duckDb;
	private ReportStore $store;

	protected function setUp(): void
	{
		parent::setUp();
		if (!is_executable(self::DUCKDB))
			self::markTestSkipped('DuckDB is needed.');

		$this->directory = sys_get_temp_dir() . '/garlic-hub-store-' . bin2hex(random_bytes(4));
		mkdir($this->directory);
		$this->duckDb = new DuckDb(new ShellExecutor(), self::DUCKDB, $this->directory . '/tmp');
		$this->store  = new ReportStore($this->duckDb, $this->directory);
	}

	protected function tearDown(): void
	{
		if (isset($this->directory))
			new Filesystem(new LocalFilesystemAdapter(dirname($this->directory)))->deleteDirectory(basename($this->directory));
		parent::tearDown();
	}

	/**
	 * @param string $batch starts with the day
	 * @throws CoreException
	 */
	private function write(string $batch, string ...$contentIds): void
	{
		$rows = '';
		foreach ($contentIds as $index => $contentId)
			$rows .= json_encode(['player_id' => 'anna', 'content_id' => $contentId, 'start_time' => '2026-12-20 0' . (9 - (int) $index) . ':00:00', 'end_time' => '2026-12-20 10:00:00'], JSON_THROW_ON_ERROR) . "\n";
		file_put_contents($this->directory . '/rows.json', $rows);

		$this->store->write(ReportType::PLAYLOG, $batch, $this->directory . '/rows.json');
	}

	/**
	 * @return list<string> without the directory of the store
	 */
	private function files(string $pattern): array
	{
		return array_map(fn(string $file): string => substr($file, strlen($this->directory) + 1), glob($this->directory . '/' . $pattern) ?: []);
	}

	/**
	 * In the order of the file.
	 *
	 * @return list<mixed>
	 * @throws CoreException
	 */
	private function contents(string $file): array
	{
		return array_column($this->duckDb->query('SELECT content_id FROM read_parquet(' . DuckDb::quote($this->directory . '/' . $file) . ')'), 'content_id');
	}

	/**
	 * Sorted by player and time the queries read only a part of the file.
	 *
	 * @throws CoreException
	 */
	public function testAFileIsSortedAndCompressed(): void
	{
		static::assertFalse($this->store->has(ReportType::PLAYLOG, '2026-12-20-a'));

		$this->write('2026-12-20-a', 'late', 'middle', 'early');

		static::assertTrue($this->store->has(ReportType::PLAYLOG, '2026-12-20-a'));
		static::assertFalse($this->store->has(ReportType::EVENT, '2026-12-20-a'));
		static::assertSame(['early', 'middle', 'late'], $this->contents('playlog/2026-12-20/2026-12-20-a.parquet'));
		static::assertSame([['compression' => 'ZSTD']], $this->duckDb->query('SELECT DISTINCT compression FROM parquet_metadata(' . DuckDb::quote($this->directory . '/playlog/2026-12-20/2026-12-20-a.parquet') . ')'));
		static::assertSame([], $this->files('tmp/*'));
	}

	/**
	 * @throws CoreException
	 */
	public function testTheFilesAreFoundFromTheFirstDayOn(): void
	{
		foreach (['2026-12-20-a', '2026-12-21-a', '2026-12-21-b', '2026-12-22-a'] as $batch)
			$this->write($batch, 'a');

		static::assertSame(
			[$this->directory . '/playlog/2026-12-21/2026-12-21-a.parquet', $this->directory . '/playlog/2026-12-21/2026-12-21-b.parquet', $this->directory . '/playlog/2026-12-22/2026-12-22-a.parquet'],
			$this->store->findFiles(ReportType::PLAYLOG, '2026-12-21')
		);
		static::assertSame([], $this->store->findFiles(ReportType::EVENT, '2026-12-21'));
	}

	/**
	 * A day with one file, with an unfinished batch or today stays, and does not stop the days after it.
	 *
	 * @throws CoreException
	 */
	public function testOnlyTheFinishedDaysAreMerged(): void
	{
		foreach (['2026-12-20-a', '2026-12-21-a', '2026-12-21-b', '2026-12-22-a', '2026-12-22-b', '2026-12-23-a', '2026-12-23-b'] as $batch)
			$this->write($batch, $batch);

		$this->store->compact(ReportType::PLAYLOG, '2026-12-23', ['2026-12-21']);

		static::assertSame([
			'playlog/2026-12-20/2026-12-20-a.parquet',
			'playlog/2026-12-21/2026-12-21-a.parquet', 'playlog/2026-12-21/2026-12-21-b.parquet',
			'playlog/2026-12-22/2026-12-22.parquet',
			'playlog/2026-12-23/2026-12-23-a.parquet', 'playlog/2026-12-23/2026-12-23-b.parquet',
		], $this->files('playlog/*/*'));
		static::assertEqualsCanonicalizing(['2026-12-22-a', '2026-12-22-b'], $this->contents('playlog/2026-12-22/2026-12-22.parquet'));
		static::assertSame([], $this->files('tmp/*'));
	}

	/**
	 * A merge which stopped has left its old files: they are not overwritten, and repair() clears the way.
	 *
	 * @throws CoreException
	 */
	public function testTheRestOfAStoppedMergeIsNotOverwritten(): void
	{
		$this->write('2026-12-20-a', 'a');
		$this->write('2026-12-20-b', 'b');
		mkdir($this->directory . '/tmp/old-playlog-2026-12-20');
		touch($this->directory . '/tmp/old-playlog-2026-12-20/rest.parquet');

		try
		{
			$this->store->compact(ReportType::PLAYLOG, '2026-12-24', []);
			static::fail('The old files are in the way.');
		}
		catch (CoreException $e)
		{
			static::assertSame($this->directory . '/playlog/2026-12-20 can not be renamed to ' . $this->directory . '/tmp/old-playlog-2026-12-20.', $e->getMessage());
			static::assertCount(2, $this->files('playlog/2026-12-20/*'));
		}

		$this->store->repair();
		$this->store->compact(ReportType::PLAYLOG, '2026-12-24', []);

		static::assertSame(['playlog/2026-12-20/2026-12-20.parquet'], $this->files('playlog/*/*'));
		static::assertEqualsCanonicalizing(['a', 'b'], $this->contents('playlog/2026-12-20/2026-12-20.parquet'));
		static::assertSame([], $this->files('tmp/*'));
	}

	/**
	 * The merge stopped between the two renames: the day is only in the old directory.
	 *
	 * @throws CoreException
	 */
	public function testADayWhichIsMissingComesBack(): void
	{
		$this->write('2026-12-20-a', 'a');
		$this->write('2026-12-21-a', 'b');
		rename($this->directory . '/playlog/2026-12-20', $this->directory . '/tmp/old-playlog-2026-12-20');

		$this->store->repair();

		static::assertSame(['playlog/2026-12-20/2026-12-20-a.parquet', 'playlog/2026-12-21/2026-12-21-a.parquet'], $this->files('playlog/*/*'));
		static::assertSame([], $this->files('tmp/*'));
	}

	/**
	 * A day whose hours are merged is not counted again, the days after it are.
	 *
	 * @throws CoreException
	 */
	public function testOnlyTheNewFilesAreCounted(): void
	{
		$this->write('2026-12-20-a', 'a');
		$this->write('2026-12-20-b', 'b');
		$this->store->countPlays();
		$this->store->compact(ReportType::PLAYLOG_HOURLY, '2026-12-24', []);
		$this->write('2026-12-21-a', 'c');
		$this->store->countPlays();
		$this->write('2026-12-21-b', 'd');

		$this->store->countPlays();

		static::assertSame(
			['playlog_hourly/2026-12-20/2026-12-20.parquet', 'playlog_hourly/2026-12-21/2026-12-21-a.parquet', 'playlog_hourly/2026-12-21/2026-12-21-b.parquet'],
			$this->files('playlog_hourly/*/*')
		);
		static::assertSame(['d'], $this->contents('playlog_hourly/2026-12-21/2026-12-21-b.parquet'));
		static::assertSame([], $this->files('tmp/*'));
	}

	/**
	 * @throws CoreException
	 */
	public function testTheFirstDayWhichIsKeptStays(): void
	{
		foreach (['2026-12-19-a', '2026-12-20-a', '2026-12-21-a', '2026-12-22-a'] as $batch)
			$this->write($batch, 'a');

		$this->store->deleteOlderThan(ReportType::PLAYLOG, '2026-12-21');

		static::assertSame(['playlog/2026-12-21', 'playlog/2026-12-22'], $this->files('playlog/*'));
	}

	/**
	 * @throws CoreException
	 */
	public function testADirectoryIsCreatedWithTheOnesAboveIt(): void
	{
		ReportStore::createDirectory($this->directory . '/one/two');
		ReportStore::createDirectory($this->directory . '/one/two');
		static::assertDirectoryExists($this->directory . '/one/two');

		touch($this->directory . '/file');
		$this->expectException(CoreException::class);
		$this->expectExceptionMessage('The directory ' . $this->directory . '/file can not be created.');
		ReportStore::createDirectory($this->directory . '/file');
	}
}
