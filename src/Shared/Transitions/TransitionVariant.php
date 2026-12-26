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

/**
 * The subtypes of SMIL, see TransitionType::variants. A barWipe has four directions here: SMIL knows two of them and
 * their reverse.
 */
enum TransitionVariant: string
{
	case LEFT_TO_RIGHT         = 'leftToRight';
	case RIGHT_TO_LEFT         = 'rightToLeft';
	case TOP_TO_BOTTOM         = 'topToBottom';
	case BOTTOM_TO_TOP         = 'bottomToTop';
	case RECTANGLE             = 'rectangle';
	case DIAMOND               = 'diamond';
	case CLOCKWISE_TWELVE      = 'clockwiseTwelve';
	case CLOCKWISE_THREE       = 'clockwiseThree';
	case CLOCKWISE_SIX         = 'clockwiseSix';
	case CLOCKWISE_NINE        = 'clockwiseNine';
	case TOP_LEFT_HORIZONTAL   = 'topLeftHorizontal';
	case TOP_LEFT_VERTICAL     = 'topLeftVertical';
	case TOP_LEFT_DIAGONAL     = 'topLeftDiagonal';
	case TOP_RIGHT_DIAGONAL    = 'topRightDiagonal';
	case BOTTOM_RIGHT_DIAGONAL = 'bottomRightDiagonal';
	case BOTTOM_LEFT_DIAGONAL  = 'bottomLeftDiagonal';
	case VERTICAL              = 'vertical';
	case HORIZONTAL            = 'horizontal';
	case DIAGONAL_BOTTOM_LEFT  = 'diagonalBottomLeft';
	case DIAGONAL_TOP_LEFT     = 'diagonalTopLeft';
	case CIRCLE                = 'circle';
	case TOP_LEFT              = 'topLeft';
	case TOP_RIGHT             = 'topRight';

	public function toAttributes(bool $isReverse): string
	{
		[$subtype, $isReverse] = match ($this)
		{
			self::RIGHT_TO_LEFT => [self::LEFT_TO_RIGHT, true],
			self::BOTTOM_TO_TOP => [self::TOP_TO_BOTTOM, true],
			default             => [$this, $isReverse]
		};

		return 'subtype="' . $subtype->value . '"' . ($isReverse ? ' direction="reverse"' : '');
	}
}
