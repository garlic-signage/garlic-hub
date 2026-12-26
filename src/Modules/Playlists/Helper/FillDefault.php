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
 * What the players show after the end of a medium: the fillDefault of SMIL with all its values for the sequence of a
 * playlist. A playlist without its own value inherits the one of the playlist it is nested in, else of the index.
 */
enum FillDefault: string
{
	case INHERIT    = '';
	case REMOVE     = 'remove';
	case FREEZE     = 'freeze';
	case HOLD       = 'hold';
	case TRANSITION = 'transition';
	case AUTO       = 'auto';

	/**
	 * @return string with a space in front, empty when there is nothing to write
	 */
	public function toAttribute(): string
	{
		return $this === self::INHERIT ? '' : ' fillDefault="' . $this->value . '"';
	}
}
