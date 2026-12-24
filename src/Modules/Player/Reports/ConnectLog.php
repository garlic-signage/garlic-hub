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

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use Psr\Log\LoggerInterface;

/**
 * Notes that a player asked for its index. The player waits for the answer, so this is only a line in a file:
 * ConnectLogCollector takes it from there. There is a file per minute, a file of a minute which is over gets no more lines.
 */
readonly class ConnectLog
{
	public function __construct(private Config $config, private string $directory, private LoggerInterface $logger) {}

	public function record(string $uuid, int $refresh): void
	{
		try
		{
			if ($uuid === '' || !$this->isOn())
				return;

			ReportStore::createDirectory($this->directory);
			$line = json_encode(['player_id' => $uuid, 'connected_at' => gmdate('Y-m-d\TH:i:s\Z'), 'refresh' => max(1, min(86400, $refresh))]);
			if (@file_put_contents($this->directory . '/' . gmdate('Y-m-d-Hi') . '.jsonl', $line . "\n", FILE_APPEND | LOCK_EX) === false)
				$this->logger->error('The connect of ' . $uuid . ' can not be written to ' . $this->directory . '.');
		}
		catch (CoreException $e)
		{
			// the player gets its index anyway
			$this->logger->error('The connect of ' . $uuid . ' is lost: ' . $e->getMessage());
		}
	}

	/**
	 * Without the scheduler nobody collects the files, without the address of the API nobody takes them.
	 *
	 * @throws CoreException
	 */
	private function isOn(): bool
	{
		return $this->config->isSwitchOn('enabled', 'player', 'Reports')
			&& $this->config->isSwitchOn('enabled', 'system', 'Scheduler')
			&& ($this->config->getConfigValue('server', 'player', 'Reports') !== 'external' || $this->config->getConfigValue('report_api_url', 'player', 'Reports') !== '');
	}
}
