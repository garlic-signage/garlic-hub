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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/**
 * What stands behind the content ids of the play log, see ContentId.
 */
readonly class ReportContentRepository
{
	public function __construct(private Connection $connection) {}

	/**
	 * A deleted file keeps its name until it is removed from the trash. The same file can be there several times.
	 *
	 * @param list<string> $checksums
	 * @return array<string,array{name: string, thumb_extension: string}> checksum => file
	 * @throws Exception
	 */
	public function findMedia(array $checksums): array
	{
		$media = [];
		foreach (array_chunk($checksums, 500) as $chunk)
		{
			$rows = $this->connection->fetchAllAssociative('SELECT checksum, filename, thumb_extension FROM mediapool_files WHERE checksum IN (?) ORDER BY deleted DESC, upload_time DESC', [$chunk], [ArrayParameterType::STRING]);
			foreach ($rows as $row)
				$media[(string) $row['checksum']] = ['name' => (string) $row['filename'], 'thumb_extension' => (string) $row['thumb_extension']];
		}

		return $media;
	}

	/**
	 * Only a template has its content: the name of its image depends on it.
	 *
	 * @param list<int> $itemIds
	 * @return array<int,array{item_id: int, item_name: string, item_type: string, content_data: string}> item_id => item
	 * @throws Exception
	 */
	public function findItems(array $itemIds): array
	{
		$items = [];
		foreach (array_chunk($itemIds, 500) as $chunk)
		{
			$rows = $this->connection->fetchAllAssociative("SELECT item_id, item_name, item_type, CASE WHEN item_type = 'template' THEN content_data ELSE '' END AS content_data FROM playlists_items WHERE item_id IN (?)", [$chunk], [ArrayParameterType::INTEGER]);
			foreach ($rows as $row)
				$items[(int) $row['item_id']] = ['item_id' => (int) $row['item_id'], 'item_name' => (string) $row['item_name'], 'item_type' => (string) $row['item_type'], 'content_data' => (string) $row['content_data']];
		}

		return $items;
	}

	/**
	 * @param list<int> $playlistIds
	 * @return array<int,string> playlist_id => name
	 * @throws Exception
	 */
	public function findPlaylistNames(array $playlistIds): array
	{
		$names = [];
		foreach (array_chunk($playlistIds, 500) as $chunk)
			$names += array_map(strval(...), $this->connection->fetchAllKeyValue('SELECT playlist_id, playlist_name FROM playlists WHERE playlist_id IN (?)', [$chunk], [ArrayParameterType::INTEGER]));

		return $names;
	}
}
