<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2024 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

namespace App\Modules\Mediapool\Repositories;

use App\Framework\Database\Where;
use App\Framework\Database\BaseRepositories\SqlBase;
use App\Framework\Database\BaseRepositories\Traits\CrudTraits;
use App\Framework\Database\BaseRepositories\Traits\FindOperationsTrait;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/**
 * Class FilesRepository
 *
 * A repository for managing file data in the mediapool. Handles CRUD operations
 * and retrieving file metadata with related user and ownership details.
 */
class FilesRepository extends SqlBase
{
	use CrudTraits;
	use FindOperationsTrait;

	public function __construct(Connection $connection)
	{
		parent::__construct($connection,'mediapool_files', 'media_id');
	}

	/**
	 * @return array{
	 *     username: string, company_id:int, media_id:string, UID:int, node_id:int,
	 *      upload_time:string, checksum:string, mimetype:string, metadata:string, tags:string,
	 *      filename:string, extension:string, thumb_extension:string, media_description:string,
	 *     config_data:string}
	 * @throws Exception
	 */
	public function findAllWithOwnerById(string $mediaId): array
	{
		$select     = ['user_main.username', 'company_id', 'media_id', $this->table.'.UID', 'node_id', 'upload_time', 'checksum', 'mimetype', 'metadata', 'tags', 'filename', 'extension', 'thumb_extension', 'media_description', 'config_data'];
		$join       = ['user_main' => 'user_main.UID=' . $this->table . '.UID'];
		$where      = [
			'media_id' => $mediaId,
			'deleted' => 0
		];

		/** @var array{
		 * username: string, company_id:int, media_id:string, UID:int, node_id:int,
		 * upload_time:string, checksum:string, mimetype:string, metadata:string, tags:string,
		 * filename:string, extension:string, thumb_extension:string, media_description:string,
		 * config_data:string} $result */
		$result = $this->getFirstDataSet($this->findAllByWithFields($select, $where, $join));

		return $result;
	}

	/**
	 * @return array<string,mixed>|array<empty,empty>
	 * @throws Exception
	 */
	public function findAllWithOwnerByCheckSum(string $checksum): array
	{
		$select     = ['user_main.username', 'company_id', 'media_id', $this->table.'.UID', 'node_id', 'upload_time', 'checksum', 'mimetype', 'metadata', 'tags', 'filename', 'extension', 'thumb_extension', 'media_description', 'config_data'];
		$join       = ['user_main' => 'user_main.UID=' . $this->table . '.UID'];
		$where      = [
			'checksum' => $checksum
		];

		return $this->getFirstDataSet($this->findAllByWithFields($select, $where, $join));
	}

	/**
	 * @return list<array<string,mixed>>
	 * @throws Exception
	 */
	public function findAllByNodeId(int $nodeId, string $filter = ''): array
	{
		$select     = ['user_main.username', 'company_id', 'media_id', 'node_id', $this->table.'.UID', 'upload_time', 'checksum', 'mimetype', 'metadata', 'tags', 'filename', 'extension', 'thumb_extension', 'media_description'];
		$join       = ['user_main' => 'user_main.UID=' . $this->table . '.UID'];
		$where      = [
			'node_id' => $nodeId,
			'deleted' => 0
		];

		if ($filter !== '')
			$where[] = Where::startsWith('mimetype', $filter);

		$order_by   = [['sort' => 'upload_time', 'order' => 'DESC']];

		return $this->findAllByWithFields($select, $where, $join, [], '', $order_by);
	}

	/**
	 * A medium with the file which is not deleted and in a directory the user may read.
	 *
	 * @param Where|null $readable the directories the user may read, null for all
	 * @throws Exception
	 */
	public function existsReadable(string $checksum, string $extension, ?Where $readable): bool
	{
		$join  = ['mediapool_nodes' => 'mediapool_nodes.node_id=' . $this->table . '.node_id'];
		$where = ['deleted' => 0, 'checksum' => $checksum, 'extension' => $extension];
		if ($readable !== null)
			$where[] = $readable;

		return $this->findAllByWithFields([$this->table . '.media_id'], $where, $join, ['first' => 0, 'max' => 1]) !== [];
	}

	/**
	 * @param list<string> $extensions
	 * @param Where|null $readable the directories the user may read, null for all
	 * @return list<array<string,mixed>> the newest first
	 * @throws Exception
	 */
	public function findReadableByExtensions(array $extensions, ?Where $readable): array
	{
		$join  = ['mediapool_nodes' => 'mediapool_nodes.node_id=' . $this->table . '.node_id'];
		$where = ['deleted' => 0, Where::in('extension', $extensions, ArrayParameterType::STRING)];
		if ($readable !== null)
			$where[] = $readable;

		return $this->findAllByWithFields(['media_id', 'filename', 'checksum', 'extension', 'upload_time'], $where, $join, [], '', [['sort' => 'upload_time', 'order' => 'DESC']]);
	}

	/**
	 * The media whose tags, file name or description contain the term, the newest first.
	 *
	 * @param Where|null $readable the directories the user may read, null for all
	 * @return list<array<string,mixed>>
	 * @throws Exception
	 */
	public function search(string $term, string $filter, ?Where $readable, int $max): array
	{
		$select = ['user_main.username', 'company_id', 'media_id', $this->table.'.node_id', $this->table.'.UID', 'upload_time', 'checksum', 'mimetype', 'metadata', 'tags', 'filename', 'extension', 'thumb_extension', 'media_description'];
		$join   = [
			'user_main'       => 'user_main.UID=' . $this->table . '.UID',
			'mediapool_nodes' => 'mediapool_nodes.node_id=' . $this->table . '.node_id'
		];
		$where  = [
			'deleted' => 0,
			Where::anyOf(Where::contains('tags', $term), Where::contains('filename', $term), Where::contains('media_description', $term))
		];
		if ($filter !== '')
			$where[] = Where::startsWith('mimetype', $filter);
		if ($readable !== null)
			$where[] = $readable;

		$orderBy = [['sort' => 'upload_time', 'order' => 'DESC']];

		return $this->findAllByWithFields($select, $where, $join, ['first' => 0, 'max' => $max], '', $orderBy);
	}

	/**
	 * The triggers of the items mark their playlists as changed, so they have to be exported again.
	 *
	 * @throws Exception
	 */
	public function touchPlaylistItems(string $checksum): void
	{
		$this->connection->executeStatement('UPDATE playlists_items SET last_update = CURRENT_TIMESTAMP WHERE file_resource = ?', [$checksum]);
	}
}
