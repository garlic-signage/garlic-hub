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

use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\Sinks\ConnectSink;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use Psr\Log\LoggerInterface;

/**
 * Brings the files of ConnectLog to the history of garlic-hub or to garlic-analytics.
 *
 * The files of a batch are moved to a directory of their own first. A batch which was not taken is given again
 * unchanged with the next run, so the sink recognizes what it already has.
 */
readonly class ConnectLogCollector
{
	private const int KEEP_DAYS = 7;

	/** a player asks with HEAD and fetches a new index at once with GET: that is one connect */
	private const int SAME_CONNECT_SECONDS = 10;

	public function __construct(private ConnectSink $sink, private string $directory, private LoggerInterface $logger) {}

	/**
	 * @throws CoreException
	 */
	public function collect(DateTimeImmutable $now): void
	{
		$now = $now->setTimezone(new DateTimeZone('UTC'));
		$this->createBatch($now);

		foreach (glob($this->directory . '/*', GLOB_ONLYDIR) ?: [] as $directory)
		{
			$batch = basename($directory);
			if ($batch < $now->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d'))
				$this->logger->error('The connects of ' . $batch . ' were not taken for ' . self::KEEP_DAYS . ' days and are deleted.');
			else
				$this->sink->take($batch, $this->read($directory));

			array_map(unlink(...), glob($directory . '/*') ?: []);
			rmdir($directory);
		}
	}

	/**
	 * @throws CoreException
	 */
	private function createBatch(DateTimeImmutable $now): void
	{
		// a request of the minute before may still be writing
		$end   = $now->modify('-1 minute')->format('Y-m-d-Hi');
		$files = array_filter(glob($this->directory . '/*.jsonl') ?: [], static fn(string $file): bool => basename($file, '.jsonl') < $end);
		if ($files === [])
			return;

		$directory = $this->directory . '/' . $now->format('Y-m-d-His') . '-' . bin2hex(random_bytes(4));
		ReportStore::createDirectory($directory);
		foreach ($files as $file)
			ReportStore::rename($file, $directory . '/' . basename($file));
	}

	/**
	 * @return Generator<int,array{player_id: string, connected_at: string, refresh: int}>
	 */
	private function read(string $directory): Generator
	{
		$last = [];
		foreach (glob($directory . '/*.jsonl') ?: [] as $file)
		{
			foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line)
			{
				$connect = json_decode($line, true);
				// the disk was full or the server went down
				if (!is_array($connect) || !is_string($connect['player_id'] ?? null) || !is_string($connect['connected_at'] ?? null) || !is_int($connect['refresh'] ?? null))
					continue;

				$time = (int) strtotime($connect['connected_at']);
				if (abs($time - ($last[$connect['player_id']] ?? 0)) < self::SAME_CONNECT_SECONDS)
					continue;

				$last[$connect['player_id']] = $time;
				yield ['player_id' => $connect['player_id'], 'connected_at' => $connect['connected_at'], 'refresh' => $connect['refresh']];
			}
		}
	}
}
