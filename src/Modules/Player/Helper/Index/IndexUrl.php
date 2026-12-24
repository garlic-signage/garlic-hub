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

namespace App\Modules\Player\Helper\Index;

use App\Framework\Http\Https;

/**
 * The address of the index as the player called it. A player takes the address of its task list as it is and does
 * not complete it, so it has to be absolute. A host in the settings (index_server_url) goes first, see PlayerEntity.
 */
class IndexUrl
{
	private const string HOST_PATTERN = '/^([a-z0-9._-]+|\[[0-9a-f:.]+\])(:\d{1,5})?$/iD';

	/**
	 * @param array<string,mixed> $server
	 */
	public static function fromServer(array $server): string
	{
		$host = $server['HTTP_HOST'] ?? '';
		if (!is_string($host) || preg_match(self::HOST_PATTERN, $host) !== 1)
			return '';

		return (Https::isActive() ? 'https' : 'http') . '://' . $host . '/smil-index';
	}
}
