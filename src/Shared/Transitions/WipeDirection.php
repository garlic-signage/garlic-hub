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

namespace App\Shared\Transitions;

enum WipeDirection: string
{
	case LEFT_TO_RIGHT = 'leftToRight';
	case RIGHT_TO_LEFT = 'rightToLeft';
	case TOP_TO_BOTTOM = 'topToBottom';
	case BOTTOM_TO_TOP = 'bottomToTop';

	/**
	 * SMIL knows two directions and the reverse of them.
	 */
	public function toAttributes(): string
	{
		return match ($this)
		{
			self::LEFT_TO_RIGHT => 'subtype="leftToRight"',
			self::RIGHT_TO_LEFT => 'subtype="leftToRight" direction="reverse"',
			self::TOP_TO_BOTTOM => 'subtype="topToBottom"',
			self::BOTTOM_TO_TOP => 'subtype="topToBottom" direction="reverse"'
		};
	}
}
