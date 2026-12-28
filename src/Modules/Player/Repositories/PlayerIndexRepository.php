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
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Repository class for handling player data operations in the database.
 * Provides methods such as fetching player by ID, updating last access timestamp,
 * and managing serialization/deserialization of player-specific attributes.
 */
class PlayerIndexRepository extends SqlBase
{
	use CrudTraits;
	use FindOperationsTrait;

	public function __construct(Connection $connection)
	{
		parent::__construct($connection,'player', 'player_id');
	}

	/**
	 * @param array<string,mixed> $saveData
	 * @throws Exception
	 */
	public function insertPlayer(array $saveData): int
	{
		$saveData = $this->implodeSaveData($saveData);

		return (int) $this->insert($saveData);
	}

	/**
	 * The firmware, too: it changes with an update or a supervisor which was installed later.
	 *
	 * @throws Exception
	 */
	public function updateLastAccess(int $id, string $firmware): void
	{
		$this->connection->executeStatement(
			'UPDATE '.$this->table.' SET last_access = CURRENT_TIMESTAMP, firmware = ? WHERE player_id = ?',
			[$firmware, $id],
			[ParameterType::STRING, ParameterType::INTEGER]
		);
	}

	/**
	 * Only when the commands are still the ones which were read: a command which was added since then is not lost.
	 *
	 * @param list<string> $current
	 * @param list<string> $new
	 * @throws Exception
	 */
	public function replaceCommands(int $id, array $current, array $new): bool
	{
		$affected = $this->connection->executeStatement(
			'UPDATE '.$this->table.' SET commands = ? WHERE player_id = ? AND commands = ?',
			[implode(',', $new), $id, implode(',', $current)],
			[ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING]
		);

		return $affected === 1;
	}

	/**
	 * @return array<string,mixed>
	 * @throws Exception
	 */
	public function findPlayerById(int $Id): array
	{
		$queryBuilder = $this->connection->createQueryBuilder();
		$this->buildQueryForIndex($queryBuilder);
		$queryBuilder->where('player_id = :id');
		$queryBuilder->setParameter('id', $Id);
		$result = $queryBuilder->executeQuery()->fetchAssociative();
		if ($result === false)
			return [];

		return $this->expandResult($result);
	}

	/**
	 * @return array<string,mixed>
	 * @throws Exception
	 */
	public function findPlayerByUuid(string $uuid): array
	{
		// skip overhead
		$queryBuilder = $this->connection->createQueryBuilder();
		$this->buildQueryForIndex($queryBuilder);
		$queryBuilder->where('uuid = :uuid');
		$queryBuilder->setParameter('uuid', $uuid);

		$result = $queryBuilder->executeQuery()->fetchAssociative();
		if (empty($result))
			return [];

		return $this->expandResult($result);
	}

	private function buildQueryForIndex(QueryBuilder $queryBuilder): void
	{
		$queryBuilder->select('player_id, status, licence_id, model, firmware, refresh, '.$this->table.'.UID, uuid, '.$this->table.'.player_name,  commands, reports, location_data, location_longitude, location_latitude, '.$this->table.'.playlist_id, '.$this->table.'.last_update as updated_player, '.$this->table.'.properties, playlist_mode, playlist_name, layout, playlists.last_update as last_update_playlist, categories, remote_administration, screen_times');
		$queryBuilder->from($this->table);
		$queryBuilder->leftJoin($this->table, 'playlists', '', 'playlists.playlist_id = ' . $this->table . '.playlist_id');
	}

	/**
	 * @param array<string,mixed> $result
	 * @return array<string,mixed>
	 */
	private function expandResult(array $result): array
	{
		$result['commands']              = $this->secureExplode($result['commands']);
		$result['reports']               = $this->secureExplode($result['reports']);
		$result['location_data']         = $this->secureUnserialize($result['location_data']);
		$result['properties']            = $this->secureUnserialize($result['properties']);
		$result['remote_administration'] = $this->secureUnserialize($result['remote_administration']);
		$result['categories']            = $this->secureUnserialize($result['categories']);
		$result['layout']             	 = $this->secureUnserialize($result['layout']);
		$result['screen_times']          = $this->secureUnserialize($result['screen_times']);

		return $result;
	}

	/**
	 * @param array<string,mixed> $result
	 * @return array<string,mixed>
	 */
	private function implodeSaveData(array $result): array
	{
		$result['commands']              = $this->secureImplode($result['commands']);
		$result['reports']               = $this->secureImplode($result['reports']);
		$result['location_data']         = $this->secureSerialize($result['location_data']);
		$result['properties']            = $this->secureSerialize($result['properties']);
		$result['remote_administration'] = $this->secureSerialize($result['remote_administration']);
		$result['categories']            = $this->secureSerialize($result['categories']);
		$result['screen_times']          = $this->secureSerialize($result['screen_times']);

		return $result;
	}
}