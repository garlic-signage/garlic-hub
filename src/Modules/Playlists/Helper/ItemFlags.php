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

namespace App\Modules\Playlists\Helper;

/**
 * Represents a set of flags that define the states or capabilities of an item.
 * The flags are defined as integer values and can be used to manage state conditions,
 * such as whether an item is disabled, locked, or has logging functionality enabled.
 */
enum ItemFlags: int
{
	case disabled = 1;
	case locked = 2;
	case loggable = 4;

	public function isIn(int $flags): bool
	{
		return ($flags & $this->value) !== 0;
	}

	public function set(int $flags, bool $value): int
	{
		return $value ? $flags | $this->value : $flags & ~$this->value;
	}
}