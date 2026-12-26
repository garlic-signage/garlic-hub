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

namespace App\Modules\Playlists\Services;

use App\Framework\Helper\Serialization;
use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Repositories\PlaylistsRepository;
use Doctrine\DBAL\Exception;

/**
 * All playlists which play with a playlist: the ones in its items and in the zones of a multizone playlist.
 */
readonly class NestedPlaylists
{
	public function __construct(private ItemsRepository $itemsRepository, private PlaylistsRepository $playlistsRepository) {}

	/**
	 * @return non-empty-list<int> the playlist itself is the first one
	 * @throws Exception
	 */
	public function findIds(int $playlistId): array
	{
		$ids = [$playlistId];
		// the list grows while it is read, a playlist which contains itself is in it only once
		for ($index = 0; $index < count($ids); $index++)
		{
			foreach ($this->findChildren($ids[$index]) as $childId)
			{
				if ($childId > 0 && !in_array($childId, $ids, true))
					$ids[] = $childId;
			}
		}

		return $ids;
	}

	/**
	 * @return list<int>
	 * @throws Exception
	 */
	private function findChildren(int $playlistId): array
	{
		$children = [];
		foreach ($this->itemsRepository->findAllPlaylistItemsByPlaylistId($playlistId) as $item)
			$children[] = (int) $item['file_resource'];

		$playlist = $this->playlistsRepository->findFirstBy(['playlist_id' => $playlistId]);
		$zones    = Serialization::unserializeSecure($playlist['layout'] ?? null)['zones'] ?? [];
		foreach (is_array($zones) ? $zones : [] as $zone)
			$children[] = is_array($zone) && is_numeric($zone['zone_playlist_id'] ?? null) ? (int) $zone['zone_playlist_id'] : 0;

		return $children;
	}
}
