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

namespace App\Modules\Playlists\Collector\Contracts;

use App\Modules\Playlists\Helper\FillDefault;

/**
 * Interface ContentReaderInterface
 *
 * Provides methods for initializing and loading data related to a playlist.
 */
interface ContentReaderInterface
{
	public function init(int $playlistId): static;

	public function loadPlaylistItems(): string;
	public function loadPlaylistPrefetch(): string;
	public function loadPlaylistExclusive(): string;
	public function loadFillDefault(): FillDefault;

	/**
	 * @return array<string,mixed>
	 */
	public function loadLayout(): array;
}