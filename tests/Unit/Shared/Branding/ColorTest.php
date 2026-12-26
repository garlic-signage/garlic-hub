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

namespace Tests\Unit\Shared\Branding;

use App\Shared\Branding\Color;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class ColorTest extends TestCase
{
	private function color(string $hex): Color
	{
		$color = Color::fromHex($hex);
		static::assertNotNull($color);

		return $color;
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function noColors(): array
	{
		return ['empty' => [''], 'name' => ['red'], 'short' => ['#fff'], 'too long' => ['#0011223'], 'css' => ['#001122;}body{'], 'line break' => ["#001122\n"], 'no hex' => ['#00112g']];
	}

	#[Group('units')]
	#[DataProvider('noColors')]
	public function testOnlySixHexDigitsAreAColor(string $value): void
	{
		static::assertNull(Color::fromHex($value));
	}

	#[Group('units')]
	public function testAColorIsWrittenInLowerCase(): void
	{
		static::assertSame('#c0ffee', $this->color('#C0FFEE')->toHex());
		static::assertSame('rgba(1, 2, 255, 0.05)', $this->color('#0102ff')->toRgba('0.05'));
	}

	#[Group('units')]
	public function testAMixIsBetweenTheTwoColors(): void
	{
		static::assertSame('#006240', $this->color('#007a50')->mix(Color::black(), 0.2)->toHex());
		static::assertSame('#808080', Color::black()->mix(Color::white(), 0.5)->toHex());
	}

	#[Group('units')]
	public function testTheContrastIsTheOneOfTheWcag(): void
	{
		static::assertEqualsWithDelta(21.0, Color::white()->contrastTo(Color::black()), 0.001);
		static::assertEqualsWithDelta(1.0, $this->color('#123456')->contrastTo($this->color('#123456')), 0.001);
		static::assertEqualsWithDelta(4.48, Color::white()->contrastTo($this->color('#777777')), 0.005);
	}

	#[Group('units')]
	public function testTheTextIsReadableOnTheColor(): void
	{
		static::assertSame('#ffffff', $this->color('#007a50')->textColor()->toHex());
		static::assertSame('#000000', $this->color('#ffdd00')->textColor()->toHex());
	}

	#[Group('units')]
	public function testADarkColorIsLightenedForADarkBackground(): void
	{
		$background = $this->color('#1e242a');

		static::assertSame('#ffdd00', $this->color('#ffdd00')->lightenFor($background, 4.5)->toHex());
		$lightened = $this->color('#000080')->lightenFor($background, 4.5);
		static::assertGreaterThanOrEqual(4.5, $lightened->contrastTo($background));
		static::assertSame('#ffffff', Color::black()->lightenFor($background, 21.0)->toHex());
	}
}
