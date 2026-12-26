<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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
use App\Framework\Database\BaseRepositories\Traits\CrudTraits;
use App\Framework\Database\BaseRepositories\Traits\FindOperationsTrait;
use App\Framework\Database\Where;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/**
 * The PlayerRepository class is responsible for managing database operations
 * related to players. The datatable filtering is done by PlayerFilterDefinition.
 */
class PlayerRepository extends SqlBase
{
	use CrudTraits;
	use FindOperationsTrait;

	public function __construct(Connection $connection)
	{
		parent::__construct($connection,'player', 'player_id');
	}

	/**
	 * @return array<string,mixed>
	 * @throws Exception
	 */
	public function findFirstWithUserName(int $playerId): array
	{
		$select = [$this->table.'.*', 'user_main.username', 'user_main.company_id'];
		$join   = ['user_main' => 'user_main.UID=' . $this->table . '.UID'];

		return $this->findAllByWithFields($select, ['player_id' => $playerId], $join)[0] ?? [];
	}

	/**
	 * @return array<string,int> UUID => player_id
	 * @throws Exception
	 */
	public function findIdsByUuid(): array
	{
		return array_map(intval(...), $this->connection->fetchAllKeyValue('SELECT uuid, player_id FROM ' . $this->table));
	}

	/**
	 * @return list<int>
	 * @throws Exception
	 */
	public function findIdsByOwner(int $UID): array
	{
		return array_map(intval(...), array_column($this->findAllByWithFields(['player_id'], [Where::equals('UID', $UID)]), 'player_id'));
	}

	/**
	 * The first players by name for an autocomplete, null as ids means all players.
	 *
	 * @param list<int>|null $playerIds
	 * @return list<array<string,mixed>>
	 * @throws Exception
	 */
	public function findByName(string $name, ?array $playerIds): array
	{
		$where = [Where::contains('player_name', $name)];
		if ($playerIds !== null)
			$where[] = Where::in('player_id', $playerIds);

		return $this->findAllByWithFields(['player_id', 'player_name'], $where, [], ['first' => 0, 'max' => 20], '', [['sort' => 'player_name']]);
	}

	/**
	 * @param list<int>|null $playerIds null means all players
	 * @return list<array<string,mixed>>
	 * @throws Exception
	 */
	public function findLocations(?array $playerIds): array
	{
		return $this->findAllByWithFields(['player_id', 'uuid', 'player_name', 'location_name', 'location_city'], $playerIds === null ? [] : [Where::in('player_id', $playerIds)], [], [], '', [['sort' => 'player_name']]);
	}

	/**
	 * Without UID all players (module admin), with UID the own ones and the shared ones, like the list.
	 *
	 * @param list<int> $sharedPlayerIds
	 * @return array<string,mixed>
	 * @throws Exception
	 */
	public function findAllForDashboard(?int $UID = null, array $sharedPlayerIds = []): array
	{
		$where  = '';
		$params = [];
		$types  = [];
		if ($UID !== null)
		{
			$where         = ' WHERE (player.UID = :uid';
			$params['uid'] = $UID;
			if ($sharedPlayerIds !== [])
			{
				$where                .= ' OR player.player_id IN (:shared_ids)';
				$params['shared_ids'] = $sharedPlayerIds;
				$types['shared_ids']  = ArrayParameterType::INTEGER;
			}
			$where .= ')';
		}

		$platform   = $this->connection->getDatabasePlatform();
		$driverName = strtolower(str_replace('Doctrine\DBAL\Platforms\\', '', get_class($platform)));
		if ($driverName === 'sqliteplatform')
		{
			$sql = "SELECT
				SUM(CASE WHEN last_access >= DATETIME('now', '-' || (2 * refresh) || ' seconds') THEN 1 ELSE 0 END) AS active,
				SUM(CASE WHEN last_access < DATETIME('now', '-' || (2 * refresh) || ' seconds')
						 AND last_access >= DATETIME('now', '-' || (4 * refresh) || ' seconds') THEN 1 ELSE 0 END) AS pending,
				SUM(CASE WHEN last_access < DATETIME('now', '-' || (4 * refresh) || ' seconds') THEN 1 ELSE 0 END) AS inactive
			FROM
				player" . $where;
		}
		else
		{
			$sql = 'SELECT
            SUM(CASE WHEN last_access >= DATE_SUB(NOW(), INTERVAL (2 * refresh) SECOND) THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN last_access < DATE_SUB(NOW(), INTERVAL (2 * refresh) SECOND)
                      AND last_access >= DATE_SUB(NOW(), INTERVAL (4 * refresh) SECOND) THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN last_access < DATE_SUB(NOW(), INTERVAL (4 * refresh) SECOND) THEN 1 ELSE 0 END) AS inactive
        FROM
            player' . $where;
		}

		$result = $this->connection->fetchAssociative($sql, $params, $types);
		if ($result === false)
			return [];

		return $result;
	}

	/**
	 * @param int[] $playlistIds
	 * @return list<array<string,mixed>>
	 * @throws Exception
	 */
	public function findPlaylistIdsByPlaylistIds(array $playlistIds): array
	{
		if (empty($playlistIds))
			return [];

		$sql = 'SELECT playlist_id FROM '.$this->getTable().' WHERE playlist_id IN(?)';

		return $this->connection->executeQuery($sql, [array_map(intval(...), $playlistIds)], [ArrayParameterType::INTEGER])->fetchAllAssociative();
	}
}
