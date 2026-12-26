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
			'left to right' => [['type' => 'barWipe', 'direction' => 'leftToRight', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="leftToRight" dur="1s" />']],
			'right to left' => [['type' => 'barWipe', 'direction' => 'rightToLeft', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="leftToRight" direction="reverse" dur="1s" />']],
			'top to bottom' => [['type' => 'barWipe', 'direction' => 'topToBottom', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="topToBottom" dur="1s" />']],
			'bottom to top' => [['type' => 'barWipe', 'direction' => 'bottomToTop', 'duration' => 1], ['<transition xml:id="x" type="barWipe" subtype="topToBottom" direction="reverse" dur="1s" />']],
			'iris'          => [['type' => 'irisWipe', 'duration' => 1], ['<transition xml:id="x" type="irisWipe" subtype="rectangle" dur="1s" />']],
			'clock'         => [['type' => 'clockWipe', 'duration' => 1], ['<transition xml:id="x" type="clockWipe" subtype="clockwiseTwelve" dur="1s" />']],
			'snake'         => [['type' => 'snakeWipe', 'duration' => 1], ['<transition xml:id="x" type="snakeWipe" subtype="topLeftHorizontal" dur="1s" />']],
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
			'no direction'      => [['type' => 'barWipe']],
			'an unknown direction' => [['type' => 'barWipe', 'direction' => 'diagonal']],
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
