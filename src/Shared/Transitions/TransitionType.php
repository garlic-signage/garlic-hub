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

enum TransitionType: string
{
	/** the new medium over the picture of the one before */
	case FADE       = 'fade';
	/** the medium before into a color, the new one out of it */
	case FADE_COLOR = 'fadeColor';
	/** an edge goes over the picture of the one before */
	case BAR_WIPE   = 'barWipe';
	/** a rectangle grows from the center */
	case IRIS_WIPE  = 'irisWipe';
	/** a hand goes clockwise around the center, from twelve o'clock */
	case CLOCK_WIPE = 'clockWipe';
	/** squares fill the rows from the top left, back and forth */
	case SNAKE_WIPE = 'snakeWipe';
}
