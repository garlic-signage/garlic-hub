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
 * Which plays of a group of players count: the ones of some playlists or the ones of a file in every playlist.
 */
final readonly class ContentFilter
{
	/**
	 * @param list<int> $playlistIds
	 */
	private function __construct(public array $playlistIds, public string $checksum) {}

	/**
	 * @param non-empty-list<int> $playlistIds
	 */
	public static function ofPlaylists(array $playlistIds): self
	{
		return new self($playlistIds, '');
	}

	/**
	 * @param non-empty-string $checksum
	 */
	public static function ofFile(string $checksum): self
	{
		return new self([], $checksum);
	}
}
