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

use App\Framework\Database\DuckDb;
use App\Framework\Exceptions\CoreException;

/**
 * The history of the reports: <type>/<day of the arrival>/<batch>.parquet. A file is written beside and renamed, after
 * that it never changes: nobody waits for a lock or reads half a file, and a copy needs only the new files.
 */
readonly class ReportStore
{
	private string $temporaryDirectory;

	public function __construct(private DuckDb $duckDb, private string $directory)
	{
		$this->temporaryDirectory = $directory . '/tmp';
	}

	public function has(ReportType $type, string $batch): bool
	{
		return is_file($this->fileName($type, $batch));
	}

	/**
	 * @param string $rowsFile a JSON object per line
	 * @throws CoreException
	 */
	public function write(ReportType $type, string $batch, string $rowsFile): void
	{
		$columns = [];
		foreach ($type->columns() as $column => $definition)
			$columns[] = $column . ': ' . DuckDb::quote($definition);

		$source    = 'read_json(' . DuckDb::quote($rowsFile) . ", format='newline_delimited', columns={" . implode(', ', $columns) . '})';
		$temporary = $this->temporaryDirectory . '/' . $type->value . '-' . $batch . '.parquet';
		$this->copy($type, $source, $temporary);

		$fileName = $this->fileName($type, $batch);
		self::createDirectory(dirname($fileName));
		self::rename($temporary, $fileName);
	}

	/**
	 * Counts the plays per player, content and hour. Every file of the play log gets a file with the same name, so
	 * only the ones which are not counted yet are read. The file with the name of the day has all of them.
	 *
	 * @throws CoreException
	 */
	public function countPlays(): void
	{
		foreach ($this->findDays(ReportType::PLAYLOG) as $day)
		{
			if ($this->has(ReportType::PLAYLOG_HOURLY, $day))
				continue;

			foreach (glob($this->directory . '/' . ReportType::PLAYLOG->value . '/' . $day . '/*.parquet') ?: [] as $file)
			{
				$batch  = basename($file, '.parquet');
				$target = $this->directory . '/' . ReportType::PLAYLOG_HOURLY->value . '/' . $day . '/' . $batch . '.parquet';
				if (is_file($target))
					continue;

				$temporary = $this->temporaryDirectory . '/' . ReportType::PLAYLOG_HOURLY->value . '-' . $batch . '.parquet';
				$this->copy(
					ReportType::PLAYLOG_HOURLY,
					"(SELECT player_id, content_id, date_trunc('hour', start_time)::TIMESTAMP AS hour, 1 AS plays, greatest(date_diff('second', start_time, end_time), 0) AS duration_s FROM read_parquet(" . DuckDb::quote($file) . '))',
					$temporary
				);
				self::createDirectory(dirname($target));
				self::rename($temporary, $target);
			}
		}
	}

	/**
	 * The files of a day which is over become one.
	 *
	 * @param list<string> $openDays days with a batch which is not finished
	 * @throws CoreException
	 */
	public function compact(ReportType $type, string $today, array $openDays): void
	{
		foreach ($this->findDays($type) as $day)
		{
			if ($day >= $today || in_array($day, $openDays, true))
				continue;

			$dayDirectory = $this->directory . '/' . $type->value . '/' . $day;
			if (count(glob($dayDirectory . '/*.parquet') ?: []) < 2)
				continue;

			$new = $this->temporaryDirectory . '/new-' . $type->value . '-' . $day;
			self::createDirectory($new);
			$this->copy($type, 'read_parquet(' . DuckDb::quote($dayDirectory . '/*.parquet') . ')', $new . '/' . $day . '.parquet');

			$old = $this->temporaryDirectory . '/old-' . $type->value . '-' . $day;
			self::rename($dayDirectory, $old);
			self::rename($new, $dayDirectory);
			self::removeDirectory($old);
		}
	}

	/**
	 * @param string $firstDay the first day of the arrival
	 * @return list<string>
	 */
	public function findFiles(ReportType $type, string $firstDay): array
	{
		$files = [];
		foreach ($this->findDays($type) as $day)
		{
			if ($day >= $firstDay)
				array_push($files, ...(glob($this->directory . '/' . $type->value . '/' . $day . '/*.parquet') ?: []));
		}

		return $files;
	}

	/**
	 * When compact() was interrupted, the day is either still in the old directory or already in the new one.
	 *
	 * @throws CoreException
	 */
	public function repair(): void
	{
		foreach (ReportType::withHistory() as $type)
		{
			foreach (glob($this->temporaryDirectory . '/old-' . $type->value . '-*', GLOB_ONLYDIR) ?: [] as $old)
			{
				$dayDirectory = $this->directory . '/' . $type->value . '/' . substr($old, -10);
				if (is_dir($dayDirectory))
					self::removeDirectory($old);
				else
					self::rename($old, $dayDirectory);
			}
		}
	}

	public function deleteOlderThan(ReportType $type, string $firstDay): void
	{
		foreach ($this->findDays($type) as $day)
		{
			if ($day < $firstDay)
				self::removeDirectory($this->directory . '/' . $type->value . '/' . $day);
		}
	}

	/**
	 * @throws CoreException
	 */
	public static function createDirectory(string $directory): void
	{
		if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory))
			throw new CoreException('The directory ' . $directory . ' can not be created.');
	}

	/**
	 * @throws CoreException
	 */
	public static function rename(string $from, string $to): void
	{
		if (!@rename($from, $to))
			throw new CoreException($from . ' can not be renamed to ' . $to . '.');
	}

	/**
	 * @throws CoreException
	 */
	private function copy(ReportType $type, string $source, string $target): void
	{
		self::createDirectory($this->temporaryDirectory);
		$select = $type === ReportType::PLAYLOG_HOURLY
			? 'SELECT player_id, content_id, hour, sum(plays)::BIGINT AS plays, sum(duration_s)::BIGINT AS duration_s FROM ' . $source . ' GROUP BY player_id, content_id, hour'
			: 'SELECT * FROM ' . $source;
		$this->duckDb->run('COPY (' . $select . ' ORDER BY player_id, ' . $type->timeColumn() . ') TO ' . DuckDb::quote($target) . ' (FORMAT parquet, COMPRESSION zstd);');
	}

	/**
	 * @return list<string>
	 */
	private function findDays(ReportType $type): array
	{
		return array_map(basename(...), glob($this->directory . '/' . $type->value . '/????-??-??', GLOB_ONLYDIR) ?: []);
	}

	private function fileName(ReportType $type, string $batch): string
	{
		return $this->directory . '/' . $type->value . '/' . substr($batch, 0, 10) . '/' . $batch . '.parquet';
	}

	private static function removeDirectory(string $directory): void
	{
		array_map(unlink(...), glob($directory . '/*') ?: []);
		rmdir($directory);
	}
}
