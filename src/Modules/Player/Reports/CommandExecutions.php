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

use App\Framework\Xml\XmlParsingException;
use App\Modules\Player\Enums\PlayerCommands;

/**
 * What a player told about its last commands. The report is always in garlic-hub, wherever the others go.
 */
readonly class CommandExecutions
{
	private const int MAX_EXECUTIONS = 10;

	/**
	 * @param string $directory of the last reports of every player
	 */
	public function __construct(private ReportParser $parser, private string $directory) {}

	/**
	 * @return list<array{command: PlayerCommands, updated_at: string, state: string}> the newest first
	 */
	public function find(string $uuid): array
	{
		$file = $this->directory . '/' . ReportType::EXECUTION->value . '-' . $uuid . '.xml';
		if (!is_file($file))
			return [];

		$executions = [];
		try
		{
			foreach ($this->parser->parse(ReportType::EXECUTION, $file) as $row)
			{
				// the tasks of another server have other ids. A later line has the newer state of the same task
				$command = PlayerCommands::ofTask((string) $row['task_id']);
				if ($command !== null)
					$executions[(string) $row['task_id']] = ['command' => $command, 'updated_at' => (string) $row['updated_at'], 'state' => (string) $row['state']];
			}
		}
		catch (XmlParsingException)
		{
			return [];
		}
		usort($executions, static fn(array $a, array $b): int => $b['updated_at'] <=> $a['updated_at']);

		return array_slice($executions, 0, self::MAX_EXECUTIONS);
	}
}
