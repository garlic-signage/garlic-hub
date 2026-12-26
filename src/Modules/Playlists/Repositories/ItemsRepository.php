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

namespace App\Modules\Playlists\Repositories;

use App\Framework\Config\Config;
use App\Framework\Database\BaseRepositories\SqlBase;
use App\Framework\Database\BaseRepositories\Traits\CrudTraits;
use App\Framework\Database\BaseRepositories\Traits\FindOperationsTrait;
use App\Modules\Playlists\Helper\ItemFlags;
use App\Modules\Playlists\Helper\ItemType;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Column;

class ItemsRepository extends SqlBase
{
	use CrudTraits;
	use FindOperationsTrait;

	public function __construct(Connection $connection)
	{
		parent::__construct($connection, 'playlists_items', 'item_id');
	}

	/**
	 * The files of the mediapool which still exist, also the ones marked as deleted.
	 *
	 * @param list<string> $checksums
	 * @return list<string>
	 * @throws Exception
	 */
	public function findExistingChecksums(array $checksums): array
	{
		if ($checksums === [])
			return [];

		$existing = $this->connection->createQueryBuilder()
			->select('DISTINCT checksum')
			->from('mediapool_files')
			->where('checksum IN (:checksums)')
			->setParameter('checksums', $checksums, ArrayParameterType::STRING)
			->executeQuery()
			->fetchFirstColumn();

		// @infection-ignore-all the checksums are text in every database
		return array_map('strval', $existing);
	}

	/**
	 * Items of other playlists with one of the ids: a restored item must not take them over.
	 *
	 * @param list<int> $itemIds
	 * @return list<int>
	 * @throws Exception
	 */
	public function findItemIdsOfOtherPlaylists(int $playlistId, array $itemIds): array
	{
		if ($itemIds === [])
			return [];

		$taken = $this->connection->createQueryBuilder()
			->select('item_id')
			->from($this->table)
			->where('item_id IN (:itemIds)')
			->andWhere('playlist_id <> :playlistId')
			->setParameter('itemIds', $itemIds, ArrayParameterType::INTEGER)
			->setParameter('playlistId', $playlistId)
			->executeQuery()
			->fetchFirstColumn();

		// @infection-ignore-all the casts are for databases which give text, ours gives numbers
		return array_map('intval', $taken);
	}

	/**
	 * The columns of today: an old version may have one which is gone by now.
	 *
	 * @return list<string>
	 * @throws Exception
	 */
	public function findColumnNames(): array
	{
		// @infection-ignore-all the keys are not looked at, only the names
		return array_values(array_map(static fn(Column $column): string => $column->getName(), $this->connection->createSchemaManager()->listTableColumns($this->table)));
	}

	/**
	 * @return list<array<string, mixed>>
	 * @throws Exception
	 */
	public function findAllByPlaylistId(int $playlistId): array
	{
		$where   = ['playlist_id' => $playlistId];
		$orderBy = [['sort' => 'item_order', 'order' => 'ASC']];

		return $this->findAllBy($where,[], [], '', $orderBy);
	}

	/**
	 * @return list<array{item_id:int, item_name:string}>
	 * @throws Exception
	 */
	public function findMediaInPlaylistId(int $playlistId): array
	{
		$queryBuilder = $this->connection->createQueryBuilder();
		$queryBuilder->select('item_id, item_name')
			->from($this->table)
			->where('playlists_items.playlist_id = :playlistId')
			->andWhere('item_type in (\''.ItemType::MEDIAPOOL->value.'\', \''.ItemType::MEDIA_EXTERN->value.'\', \''.ItemType::TEMPLATE->value.'\')')
			->andWhere("mimetype LIKE 'image%' OR mimetype LIKE 'video%'")
			->setParameter('playlistId', $playlistId);

		// @phpstan-ignore-next-line // we clearly define our result in select
		return $queryBuilder->executeQuery()->fetchAllAssociative();
	}


	/**
	 * @return list<array<string,mixed>>
	 * @throws Exception
	 */
	public function findAllByPlaylistIdWithJoins(int $playlistId, string $edition): array
	{
		$queryBuilder = $this->connection->createQueryBuilder();
		$queryBuilder->from($this->table);
		$queryBuilder->where('playlists_items.playlist_id = :playlistId');
		$queryBuilder->setParameter('playlistId', $playlistId);
		$queryBuilder->orderBy('item_order', 'ASC');
		$queryBuilder->leftJoin(
			'playlists_items',
			'mediapool_files',
			'mediapool_files',
			'playlists_items.file_resource = mediapool_files.checksum'
		);

		$queryBuilder->leftJoin(
			'playlists_items',
			'playlists',
			'nested_playlist',
			'playlists_items.file_resource = nested_playlist.playlist_id'
		);

		$select = 'item_id, flags, playlists_items.playlist_id, playlists_items.UID, item_type, item_order, file_resource, datasource, item_duration, item_filesize, playlists_items.mimetype, item_name, playlists_items.properties, conditional, categories, content_data, begin_trigger, end_trigger, mediapool_files.extension, mediapool_files.thumb_extension, nested_playlist.time_limit, nested_playlist.owner_duration';

		if ($edition === Config::PLATFORM_EDITION_ENTERPRISE)
		{
			$select .= ', channels.channel_type, channels.view_mode, channels.vendor';
			$queryBuilder->leftJoin(
				'playlists_items',
				'channels',
				'channels',
				"item_type = '" . ItemType::CHANNEL->value . "' AND playlists_items.file_resource = channels.channel_id"
			);
		}

		$queryBuilder->select($select);
		// important! otherwise left join will grab an additional mediapool_files.checksum if exists
		// remember: mediapool recognises double files.
		$queryBuilder->groupBy('playlists_items.item_id');

		return $queryBuilder->executeQuery()->fetchAllAssociative();
	}

	/**
	 * This method finds all nested playlists, in a playlist
	 * @return list<array<string, mixed>>
	 * @throws Exception
	 */
	public function findAllPlaylistItemsByPlaylistId(int $playlistId): array
	{
		$where = [
			'playlist_id' => $playlistId,
			'item_type'  => ItemType::PLAYLIST->value
		];
		return $this->findAllBy($where);
	}

	/**
	 * A disabled item is not played and does not count. The player still loads its file: the size counts.
	 *
	 * @return array<string,mixed>
	 * @throws Exception
	 */
	public function sumAndCountMetricsByPlaylistIdAndOwner(int $playlistId, int $owner): array
	{
		$qb      = $this->connection->createQueryBuilder();
		$enabled = '(flags & '.ItemFlags::disabled->value.') = 0';

		$qb->select(
			'COUNT(CASE WHEN '.$enabled.' THEN 1 ELSE NULL END) AS count_items',
			'COUNT(CASE WHEN '.$enabled.' AND UID = '.$owner.' THEN 1 ELSE NULL END) AS count_owner_items',
			'SUM(item_filesize) AS filesize',
			'SUM(CASE WHEN '.$enabled.' THEN item_duration ELSE 0 END) AS duration',
			'SUM(CASE WHEN '.$enabled.' AND UID = '.$owner.' THEN item_duration ELSE 0 END) AS owner_duration'
		)
		   ->from($this->table)
		   ->where('playlist_id = :playlist_id')
		   ->setParameter('playlist_id', $playlistId);

		$result = $qb->executeQuery()->fetchAssociative();
		if ($result === false)
			return [];

		return $result;
	}

	/**
	 *  This method finds all playlists that have nested the playlistId
	 *
	 * @return list<array<string, mixed>>
	 * @throws Exception
	 */
	public function findAllPlaylistsContainingPlaylist(int $playlistId): array
	{
		$playlistsTable = 'playlists';

		$fields = [$this->table.'.item_id, '.$playlistsTable.'.*'];
		$join   = [$playlistsTable => $playlistsTable.'.playlist_id = '.$this->table.'.playlist_id'];
		$where  = [
			$this->table.'.file_resource' => $playlistId,
			$this->table.'.item_type' => ItemType::PLAYLIST->value
		];

		// sorted: the order of GROUP BY is not guaranteed by every database
		return $this->findAllByWithFields($fields, $where, $join, [], $this->table.'.playlist_id', [['sort' => $this->table.'.playlist_id', 'order' => 'ASC']]);
	}


	/**
	 * @throws Exception
	 */
	public function updatePositionsWhenInserted(int $playlistId, int $position): int
	{
		$queryBuilder = $this->connection->createQueryBuilder();
		$queryBuilder->update($this->getTable());

		$queryBuilder->set('item_order', 'item_order + 1');

		$queryBuilder->where('playlist_id = :playlist_id');
		$queryBuilder->setParameter('playlist_id', $playlistId);
		$queryBuilder->andWhere('item_order >= :item_order');
		$queryBuilder->setParameter('item_order', $position);

		return (int) $queryBuilder->executeStatement();
	}

	/**
	 * @throws Exception
	 */
	public function updatePositionsWhenDeleted(int $playlistId, int $position): int
	{
		$queryBuilder = $this->connection->createQueryBuilder();
		$queryBuilder->update($this->getTable());

		$queryBuilder->set('item_order', 'item_order - 1');

		$queryBuilder->where('playlist_id = :playlist_id');
		$queryBuilder->setParameter('playlist_id', $playlistId);
		$queryBuilder->andWhere('item_order >= :item_order');
		$queryBuilder->setParameter('item_order', $position);

		return (int) $queryBuilder->executeStatement();
	}

	/**
	 * @throws Exception
	 */
	public function updateItemOrder(int $itemId, int $newOrder): int
	{
		return $this->update($itemId,['item_order' => $newOrder]);
	}

	/**
	 * @param int[] $playlistIds
	 * @return list<array<string,mixed>>
	 * @throws Exception
	 */
	public function findFileResourcesByPlaylistId(array $playlistIds): array
	{
		if (empty($playlistIds))
			return [];

		// @infection-ignore-all the ids are numbers already, the parameter type makes them integers anyway
		$ids = array_map(intval(...), $playlistIds);
		$sql = 'SELECT file_resource as playlist_id FROM '.$this->getTable().' WHERE item_type = ? AND CAST(file_resource AS UNSIGNED) IN(?)';

		return $this->connection->executeQuery(
			$sql,
			[ItemType::PLAYLIST->value, $ids],
			[ParameterType::STRING, ArrayParameterType::INTEGER]
		)->fetchAllAssociative();
	}

	/**
	 * @param int[] $templateIds
	 * @return list<array<string,mixed>> template_id and count per used template
	 * @throws Exception
	 */
	public function countFileResourcesByTemplateId(array $templateIds): array
	{
		if (empty($templateIds))
			return [];

		// @infection-ignore-all the ids are numbers already, the parameter type makes them integers anyway
		$ids = array_map(intval(...), $templateIds);
		$sql = 'SELECT file_resource as template_id, COUNT(*) as count FROM ' . $this->getTable() . ' WHERE item_type = ? AND CAST(file_resource AS UNSIGNED) IN(?) GROUP BY file_resource';

		return $this->connection->executeQuery(
			$sql,
			[ItemType::TEMPLATE->value, $ids],
			[ParameterType::STRING, ArrayParameterType::INTEGER]
		)->fetchAllAssociative();
	}

}