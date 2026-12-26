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
	case FADE           = 'fade';
	/** the medium before into a color, the new one out of it */
	case FADE_COLOR     = 'fadeColor';
	/** an edge goes over the picture of the one before */
	case BAR_WIPE       = 'barWipe';
	/** a rectangle grows from the center */
	case IRIS_WIPE      = 'irisWipe';
	/** a hand goes clockwise around the center, from twelve o'clock */
	case CLOCK_WIPE     = 'clockWipe';
	/** squares fill the rows from the top left, back and forth */
	case SNAKE_WIPE     = 'snakeWipe';
	/** the picture before opens like a door from the middle line to both sides */
	case BARN_DOOR_WIPE = 'barnDoorWipe';
	/** an ellipse grows from the center */
	case ELLIPSE_WIPE   = 'ellipseWipe';
	/** a slanted edge goes from a corner to the opposite one */
	case DIAGONAL_WIPE  = 'diagonalWipe';

	/**
	 * @return list<TransitionVariant> the first one is the one which SMIL demands of every player
	 */
	public function variants(): array
	{
		return match ($this)
		{
			self::FADE, self::FADE_COLOR => [],
			self::BAR_WIPE       => [TransitionVariant::LEFT_TO_RIGHT, TransitionVariant::RIGHT_TO_LEFT, TransitionVariant::TOP_TO_BOTTOM, TransitionVariant::BOTTOM_TO_TOP],
			self::IRIS_WIPE      => [TransitionVariant::RECTANGLE, TransitionVariant::DIAMOND],
			self::CLOCK_WIPE     => [TransitionVariant::CLOCKWISE_TWELVE, TransitionVariant::CLOCKWISE_THREE, TransitionVariant::CLOCKWISE_SIX, TransitionVariant::CLOCKWISE_NINE],
			self::BARN_DOOR_WIPE => [TransitionVariant::VERTICAL, TransitionVariant::HORIZONTAL, TransitionVariant::DIAGONAL_BOTTOM_LEFT, TransitionVariant::DIAGONAL_TOP_LEFT],
			self::ELLIPSE_WIPE   => [TransitionVariant::CIRCLE, TransitionVariant::HORIZONTAL, TransitionVariant::VERTICAL],
			self::DIAGONAL_WIPE  => [TransitionVariant::TOP_LEFT, TransitionVariant::TOP_RIGHT],
			self::SNAKE_WIPE     => [
				TransitionVariant::TOP_LEFT_HORIZONTAL, TransitionVariant::TOP_LEFT_VERTICAL, TransitionVariant::TOP_LEFT_DIAGONAL,
				TransitionVariant::TOP_RIGHT_DIAGONAL, TransitionVariant::BOTTOM_RIGHT_DIAGONAL, TransitionVariant::BOTTOM_LEFT_DIAGONAL
			]
		};
	}

	/**
	 * The directions of a barWipe are variants of their own.
	 */
	public function isReversible(): bool
	{
		return $this !== self::BAR_WIPE && $this->variants() !== [];
	}
}
