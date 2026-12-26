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

namespace App\Framework\Database;

use App\Framework\Exceptions\CoreException;
use App\Framework\System\ShellExecutor;

/**
 * Runs SQL with the command line program of DuckDB, without a database file: it only reads and writes files.
 * The limits fit a Raspberry Pi with 2 GB, what does not fit into the memory goes to the temporary directory.
 */
readonly class DuckDb
{
	private const string SETTINGS = "SET memory_limit='256MB'; SET threads=2; SET preserve_insertion_order=false; SET autoinstall_known_extensions=false; ";

	public function __construct(private ShellExecutor $shellExecutor, private string $program, private string $temporaryDirectory) {}

	/**
	 * @throws CoreException
	 */
	public function run(string $sql): void
	{
		$this->execute($sql, '');
	}

	/**
	 * Large numbers come as text: DuckDB has integers which do not fit into the ones of JSON.
	 *
	 * @return list<array<string,mixed>>
	 * @throws CoreException
	 */
	public function query(string $sql): array
	{
		$rows = json_decode($this->execute($sql, ' -json'), true);
		if (!is_array($rows))
			throw new CoreException('The answer of DuckDB is no JSON.');

		return array_values(array_filter($rows, is_array(...)));
	}

	/**
	 * The answer as a CSV file with the names of the columns, for more rows than fit into the memory.
	 *
	 * @return resource the open file, it is gone when it is closed
	 * @throws CoreException
	 */
	public function export(string $sql)
	{
		$fileName = $this->temporaryDirectory . '/export-' . bin2hex(random_bytes(8)) . '.csv';
		try
		{
			$this->run('COPY (' . $sql . ') TO ' . self::quote($fileName) . ' (FORMAT csv, HEADER);');
			$file = @fopen($fileName, 'r');
		}
		finally
		{
			if (is_file($fileName))
				unlink($fileName);
		}
		if ($file === false)
			throw new CoreException($fileName . ' can not be read.');

		return $file;
	}

	/**
	 * @throws CoreException
	 */
	private function execute(string $sql, string $option): string
	{
		$settings = self::SETTINGS . 'SET temp_directory=' . self::quote($this->temporaryDirectory) . '; ';

		// without the file of the user (~/.duckdbrc)
		$result = $this->shellExecutor->setCommand(escapeshellarg($this->program) . ' -init /dev/null' . $option . ' -c ' . escapeshellarg($settings . $sql))->execute();

		return implode("\n", $result['output']);
	}

	public static function quote(string $text): string
	{
		return "'" . str_replace("'", "''", $text) . "'";
	}
}
