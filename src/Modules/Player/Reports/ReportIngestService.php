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
use App\Framework\Xml\XmlParsingException;
use App\Modules\Player\Repositories\PlayerInventoryRepository;
use App\Modules\Player\Repositories\PlayerRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception;
use JsonException;
use Psr\Log\LoggerInterface;

/**
 * Takes the files the web server got from the players (var/devicelogs) into the history and the inventory.
 *
 * The files of a batch are moved to a directory of their own first. A batch which was interrupted is finished with the
 * next run: what is already in the history is not written again. Files of unknown players are deleted, broken ones
 * are kept in "failed" for a week.
 */
readonly class ReportIngestService
{
	private const int BATCH_SIZE       = 500;
	private const int KEEP_FAILED_DAYS = 7;

	/**
	 * @param array<string,int> $retentionDays value of the ReportType => days
	 */
	public function __construct(
		private PlayerRepository $playerRepository,
		private PlayerInventoryRepository $inventoryRepository,
		private ReportParser $parser,
		private ReportStore $store,
		private string $inbox,
		private string $directory,
		private array $retentionDays,
		private LoggerInterface $logger
	) {}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	public function ingest(DateTimeImmutable $now): void
	{
		$batches = $this->findBatches();
		$files   = is_dir($this->inbox) ? array_filter(scandir($this->inbox) ?: [], static fn(string $file): bool => ReportType::fromFileName($file) !== null) : [];
		if ($batches !== [] || $files !== [])
			$this->takeIn($batches, $files, $now);

		// without new files, too: what is not counted yet can be older
		$this->store->countPlays();
	}

	/**
	 * @param list<string> $batches the ones which were interrupted
	 * @param array<int,string> $files
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	private function takeIn(array $batches, array $files, DateTimeImmutable $now): void
	{
		$players = $this->playerRepository->findIdsByUuid();
		foreach ($batches as $batch)
			$this->processBatch($batch, $players);

		foreach (array_chunk($files, self::BATCH_SIZE) as $chunk)
		{
			$batch = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d-His') . '-' . bin2hex(random_bytes(4));
			ReportStore::createDirectory($this->batchDirectory($batch));
			foreach ($chunk as $file)
				ReportStore::rename($this->inbox . '/' . $file, $this->batchDirectory($batch) . '/' . $file);

			$this->processBatch($batch, $players);
		}
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 */
	public function cleanUp(DateTimeImmutable $now): void
	{
		$now = $now->setTimezone(new DateTimeZone('UTC'));
		$this->store->repair();
		$this->store->countPlays();

		$openDays = array_map(static fn(string $batch): string => substr($batch, 0, 10), [...$this->findBatches(), ...array_map(basename(...), glob($this->directory . '/connects/*', GLOB_ONLYDIR) ?: [])]);
		foreach (ReportType::withHistory() as $type)
		{
			$this->store->deleteOlderThan($type, $now->modify('-' . max(1, $this->retentionDays[$type->value] ?? 1) . ' days')->format('Y-m-d'));
			$this->store->compact($type, $now->format('Y-m-d'), $openDays);
		}

		foreach (glob($this->directory . '/failed/*.xml') ?: [] as $file)
		{
			if (filemtime($file) < $now->getTimestamp() - self::KEEP_FAILED_DAYS * 86400)
				unlink($file);
		}

		$this->inventoryRepository->deleteWithoutPlayer();
		$this->removeFilesOfDeletedPlayers();
	}

	/**
	 * @throws Exception
	 */
	private function removeFilesOfDeletedPlayers(): void
	{
		$files = glob($this->directory . '/current/*.xml') ?: [];
		if ($files === [])
			return;

		$players = $this->playerRepository->findIdsByUuid();
		foreach ($files as $file)
		{
			if (!isset($players[substr(strstr(basename($file, '.xml'), '-') ?: '', 1)]))
				unlink($file);
		}
	}

	/**
	 * @param array<string,int> $players
	 * @throws CoreException
	 * @throws Exception
	 * @throws JsonException
	 */
	private function processBatch(string $batch, array $players): void
	{
		$reports = $this->findReports($batch, $players);
		foreach (ReportType::withHistory() as $type)
		{
			$files = $reports[$type->value] ?? [];
			if ($files !== [] && !$this->store->has($type, $batch))
				$files = $this->writeHistory($type, $batch, $files);

			foreach ($files as $path => $uuid)
				$type->isKept() ? ReportStore::rename($path, $this->currentFile($type, $uuid)) : unlink($path);
		}

		foreach ($reports[ReportType::INVENTORY->value] ?? [] as $path => $uuid)
			$this->storeInventory($path, $players[$uuid]);

		// left over from an interrupted run
		array_map(unlink(...), glob($this->batchDirectory($batch) . '/*.json') ?: []);
		rmdir($this->batchDirectory($batch));
	}

	/**
	 * @param array<string,int> $players
	 * @return array<string,array<string,string>> value of the ReportType => path => UUID of the player
	 * @throws CoreException
	 */
	private function findReports(string $batch, array $players): array
	{
		$reports = [];
		foreach (glob($this->batchDirectory($batch) . '/*.xml') ?: [] as $path)
		{
			$type = ReportType::fromFileName(basename($path));
			if ($type === null)
				continue;

			try
			{
				$uuid = $this->parser->playerId($path);
				// it becomes part of a file name
				if (isset($players[$uuid]) && preg_match('/^[A-Za-z0-9-]+$/D', $uuid) === 1)
					$reports[$type->value][$path] = $uuid;
				else
					unlink($path);
			}
			catch (XmlParsingException $e)
			{
				$this->reject($path, $e);
			}
		}

		return $reports;
	}

	/**
	 * @param array<string,string> $files path => UUID of the player
	 * @return array<string,string> without the broken files
	 * @throws CoreException
	 * @throws JsonException
	 */
	private function writeHistory(ReportType $type, string $batch, array $files): array
	{
		$rowsFile = $this->batchDirectory($batch) . '/' . $type->value . '.json';
		$rows     = @fopen($rowsFile, 'w');
		if ($rows === false)
			throw new CoreException($rowsFile . ' can not be written.');

		try
		{
			foreach ($files as $path => $uuid)
			{
				$start = max(0, (int) ftell($rows));
				try
				{
					$known = $type === ReportType::EXECUTION ? $this->findKnownExecutions($uuid) : [];
					foreach ($this->parser->parse($type, $path) as $row)
					{
						$line = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
						if (!isset($known[$line]) && fwrite($rows, $line . "\n") !== strlen($line) + 1)
							throw new CoreException($rowsFile . ' can not be written.');
					}
				}
				catch (XmlParsingException $e)
				{
					// all entries of a file or none
					ftruncate($rows, $start);
					fseek($rows, $start);
					$this->reject($path, $e);
					unset($files[$path]);
				}
			}

			$size = ftell($rows);
			fclose($rows);
			if ($size > 0)
				$this->store->write($type, $batch, $rowsFile);
		}
		finally
		{
			unlink($rowsFile);
		}

		return $files;
	}

	/**
	 * The report has the last state of every task, again and again: only the new ones are part of the history.
	 *
	 * @return array<string,true>
	 * @throws JsonException
	 */
	private function findKnownExecutions(string $uuid): array
	{
		$file = $this->directory . '/current/' . ReportType::EXECUTION->value . '-' . $uuid . '.xml';
		if (!is_file($file))
			return [];

		$known = [];
		foreach ($this->parser->parse(ReportType::EXECUTION, $file) as $row)
			$known[json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)] = true;

		return $known;
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 */
	private function storeInventory(string $path, int $playerId): void
	{
		try
		{
			$files = [];
			foreach ($this->parser->parse(ReportType::INVENTORY, $path) as $row)
				$files[] = $row;

			$this->inventoryRepository->replace($playerId, $files);
			unlink($path);
		}
		catch (XmlParsingException $e)
		{
			$this->reject($path, $e);
		}
	}

	/**
	 * @throws CoreException
	 */
	private function reject(string $path, XmlParsingException $e): void
	{
		$this->logger->warning('Report ' . basename($path) . ' is refused: ' . $e->getMessage());
		ReportStore::createDirectory($this->directory . '/failed');
		ReportStore::rename($path, $this->directory . '/failed/' . basename($path));
	}

	/**
	 * @return list<string>
	 */
	private function findBatches(): array
	{
		return array_map(basename(...), glob($this->directory . '/batches/*', GLOB_ONLYDIR) ?: []);
	}

	private function batchDirectory(string $batch): string
	{
		return $this->directory . '/batches/' . $batch;
	}

	/**
	 * @throws CoreException
	 */
	private function currentFile(ReportType $type, string $uuid): string
	{
		ReportStore::createDirectory($this->directory . '/current');

		return $this->directory . '/current/' . $type->value . '-' . $uuid . '.xml';
	}
}
