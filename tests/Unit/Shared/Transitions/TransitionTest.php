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

namespace Tests\Unit\Shared\Transitions;

use App\Shared\Transitions\Transition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class TransitionTest extends TestCase
{
	/**
	 * @return array<string,array{array<string,mixed>,list<string>}>
	 */
	public static function definitions(): array
	{
		return [
			'fade'          => [['type' => 'fade', 'duration' => '1.5'], ['<transition xml:id="x" type="fade" dur="1.5s" />']],
			'left to right' => [['type' => 'barWipe', 'variant' => 'leftToRight', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="leftToRight" dur="1s" />']],
			'right to left' => [['type' => 'barWipe', 'variant' => 'rightToLeft', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="leftToRight" direction="reverse" dur="1s" />']],
			'top to bottom' => [['type' => 'barWipe', 'variant' => 'topToBottom', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="topToBottom" dur="1s" />']],
			'bottom to top' => [['type' => 'barWipe', 'variant' => 'bottomToTop', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="topToBottom" direction="reverse" dur="1s" />']],
			'iris'          => [['type' => 'irisWipe', 'duration' => 1], ['<transition xml:id="x" type="irisWipe" subtype="rectangle" dur="1s" />']],
			'clock'         => [['type' => 'clockWipe', 'duration' => 1], ['<transition xml:id="x" type="clockWipe" subtype="clockwiseTwelve" dur="1s" />']],
			'snake'         => [['type' => 'snakeWipe', 'duration' => 1], ['<transition xml:id="x" type="snakeWipe" subtype="topLeftHorizontal" dur="1s" />']],
			'iris closes'   => [['type' => 'irisWipe', 'variant' => 'diamond', 'reverse' => '1', 'duration' => 1], ['<transition xml:id="x" type="irisWipe" subtype="diamond" direction="reverse" dur="1s" />']],
			'counterclockwise' => [['type' => 'clockWipe', 'variant' => 'clockwiseSix', 'reverse' => true, 'duration' => 1], ['<transition xml:id="x" type="clockWipe" subtype="clockwiseSix" direction="reverse" dur="1s" />']],
			'diagonal snake' => [['type' => 'snakeWipe', 'variant' => 'bottomLeftDiagonal', 'duration' => 1], ['<transition xml:id="x" type="snakeWipe" subtype="bottomLeftDiagonal" dur="1s" />']],
			'barn door'     => [['type' => 'barnDoorWipe', 'duration' => 1], ['<transition xml:id="x" type="barnDoorWipe" subtype="vertical" dur="1s" />']],
			'barn door closes' => [['type' => 'barnDoorWipe', 'variant' => 'diagonalTopLeft', 'reverse' => '1', 'duration' => 1], ['<transition xml:id="x" type="barnDoorWipe" subtype="diagonalTopLeft" direction="reverse" dur="1s" />']],
			'ellipse'       => [['type' => 'ellipseWipe', 'duration' => 1], ['<transition xml:id="x" type="ellipseWipe" subtype="circle" dur="1s" />']],
			'wide ellipse'  => [['type' => 'ellipseWipe', 'variant' => 'horizontal', 'duration' => 1], ['<transition xml:id="x" type="ellipseWipe" subtype="horizontal" dur="1s" />']],
			'diagonal'      => [['type' => 'diagonalWipe', 'duration' => 1], ['<transition xml:id="x" type="diagonalWipe" subtype="topLeft" dur="1s" />']],
			'diagonal from the bottom left' => [['type' => 'diagonalWipe', 'variant' => 'topRight', 'reverse' => '1', 'duration' => 1], ['<transition xml:id="x" type="diagonalWipe" subtype="topRight" direction="reverse" dur="1s" />']],
			'a bar has no reverse' => [['type' => 'barWipe', 'variant' => 'rightToLeft', 'reverse' => '1', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="leftToRight" direction="reverse" dur="1s" />']],
			'color'         => [['type' => 'fadeColor', 'color' => '#FF0000', 'duration' => 0.1], [
				'<transition xml:id="x" type="fade" subtype="fadeFromColor" fadeColor="#ff0000" dur="0.1s" />',
				'<transition xml:id="x-out" type="fade" subtype="fadeToColor" fadeColor="#ff0000" dur="0.1s" />'
			]],
		];
	}

	/**
	 * @param array<string,mixed> $values
	 * @param list<string> $expected
	 */
	#[Group('units')]
	#[DataProvider('definitions')]
	public function testTheDefinitionInTheIndex(array $values, array $expected): void
	{
		static::assertSame($expected, Transition::create(1, $values + ['name' => 'x'])?->toSmil('x'));
	}

	/**
	 * @return array<string,array{array<string,mixed>}>
	 */
	public static function invalid(): array
	{
		return [
			'no name'           => [['name' => ' ']],
			'a long name'       => [['name' => str_repeat('a', 51)]],
			'a line break'      => [['name' => "a\nb"]],
			'an unknown type'   => [['type' => 'dissolve']],
			'an unknown variant' => [['type' => 'barWipe', 'variant' => 'diagonal']],
			'the variant of another type' => [['type' => 'clockWipe', 'variant' => 'diamond']],
			'a door is no circle' => [['type' => 'barnDoorWipe', 'variant' => 'circle']],
			'a variant as list' => [['type' => 'clockWipe', 'variant' => ['clockwiseSix']]],
			'no color'          => [['type' => 'fadeColor']],
			'a color as name'   => [['type' => 'fadeColor', 'color' => 'red']],
			'too short'         => [['duration' => 0]],
			'too long'          => [['duration' => 10.1]],
			'no duration'       => [['duration' => null]],
			'a duration as list' => [['duration' => ['1']]],
		];
	}

	/**
	 * @param array<string,mixed> $changes
	 */
	#[Group('units')]
	#[DataProvider('invalid')]
	public function testInvalidValuesAreNoTransition(array $changes): void
	{
		static::assertNull(Transition::create(1, $changes + ['name' => 'Soft', 'type' => 'fade', 'duration' => 1]));
	}
}
