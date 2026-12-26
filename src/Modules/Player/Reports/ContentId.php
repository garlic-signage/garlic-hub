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

/**
 * A content id of the play log as the export of the playlists writes it: <playlist_id>-<item_id>-<checksum> for a file
 * of the mediapool, <playlist_id>-<item_id> for anything else. Older entries have only the checksum or item<item_id>.
 */
final readonly class ContentId
{
	/**
	 * @param string $medium the same for a file in every playlist and item
	 * @param int $playlistId 0 in an older entry
	 */
	private function __construct(public string $medium, public string $checksum, public int $itemId, public int $playlistId) {}

	public static function of(string $contentId): self
	{
		if (preg_match('/^(\d{1,18})-(\d{1,18})(?:-(.+))?$/D', $contentId, $matches) === 1)
			return isset($matches[3]) ? new self($matches[3], $matches[3], (int) $matches[2], (int) $matches[1]) : new self('item' . $matches[2], '', (int) $matches[2], (int) $matches[1]);
		if (preg_match('/^item(\d{1,18})$/D', $contentId, $matches) === 1)
			return new self($contentId, '', (int) $matches[1], 0);

		return new self($contentId, $contentId, 0, 0);
	}
}
