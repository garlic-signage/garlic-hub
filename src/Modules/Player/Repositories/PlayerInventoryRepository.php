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

namespace App\Modules\Player\Repositories;

use App\Framework\Database\BaseRepositories\SqlBase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/**
 * Which player has which file: the files of the last inventory report of a player.
 */
class PlayerInventoryRepository extends SqlBase
{
	public function __construct(Connection $connection)
	{
		parent::__construct($connection, 'player_inventory', 'player_id');
	}

	/**
	 * Writes only when something changed: the players send the same inventory again and again. The time alone is no
	 * change.
	 *
	 * @param list<array<string,mixed>> $files resource_uri, state, file_size, transferred_size, last_modified
	 * @throws Exception
	 */
	public function replace(int $playerId, array $files): void
	{
		$new = [];
		foreach ($files as $file)
			$new[(string) $file['resource_uri']] = $file;

		if ($this->fingerprint(array_values($new)) === $this->fingerprint($this->findByPlayer($playerId)))
			return;

		$this->connection->transactional(function () use ($playerId, $new): void
		{
			$this->connection->delete($this->table, ['player_id' => $playerId]);
			$statement = $this->connection->prepare('INSERT INTO ' . $this->table . ' (player_id, resource_uri, checksum, state, file_size, transferred_size, last_modified) VALUES (?, ?, ?, ?, ?, ?, ?)');
			foreach ($new as $uri => $file)
			{
				foreach ([$playerId, $uri, $this->checksumOf($uri), $file['state'], $file['file_size'], $file['transferred_size'], $file['last_modified']] as $position => $value)
					$statement->bindValue($position + 1, $value);
				$statement->executeStatement();
			}
		});
	}

	/**
	 * SQLite does not check foreign keys unless it is told to.
	 *
	 * @throws Exception
	 */
	public function deleteWithoutPlayer(): void
	{
		$this->connection->executeStatement('DELETE FROM ' . $this->table . ' WHERE player_id NOT IN (SELECT player_id FROM player)');
	}

	/**
	 * @return list<array<string,mixed>>
	 * @throws Exception
	 */
	public function findByPlayer(int $playerId): array
	{
		return $this->connection->fetchAllAssociative('SELECT * FROM ' . $this->table . ' WHERE player_id = ? ORDER BY resource_uri', [$playerId]);
	}

	/**
	 * @param list<array<string,mixed>> $files
	 */
	private function fingerprint(array $files): string
	{
		$lines = array_map(static fn(array $file): string => implode("\n", [$file['resource_uri'], $file['state'], $file['file_size'], $file['transferred_size']]), $files);
		sort($lines);

		return implode("\n\n", $lines);
	}

	/**
	 * A file of the mediapool is delivered as /delivery.php/<checksum>.<extension>. Empty for any other file.
	 */
	private function checksumOf(string $uri): string
	{
		return preg_match('#/delivery\.php/([0-9a-f]{64})\.#', $uri, $matches) === 1 ? $matches[1] : '';
	}
}
