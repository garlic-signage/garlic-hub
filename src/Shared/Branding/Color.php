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

namespace App\Shared\Branding;

/**
 * A color of the design, as #rrggbb. Derives the other shades and tells whether a text is readable on it.
 */
final readonly class Color
{
	private function __construct(private int $red, private int $green, private int $blue) {}

	/**
	 * @return self|null null when it is not #rrggbb: the value gets into a stylesheet, so nothing else is accepted
	 */
	public static function fromHex(string $hex): ?self
	{
		if (preg_match('/^#[0-9a-f]{6}$/Di', $hex) !== 1)
			return null;

		return new self((int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));
	}

	public static function black(): self
	{
		return new self(0, 0, 0);
	}

	public static function white(): self
	{
		return new self(255, 255, 255);
	}

	public function toHex(): string
	{
		return sprintf('#%02x%02x%02x', $this->red, $this->green, $this->blue);
	}

	public function toRgba(string $alpha): string
	{
		return sprintf('rgba(%d, %d, %d, %s)', $this->red, $this->green, $this->blue, $alpha);
	}

	/**
	 * @param float $share how much of the other color, 0 to 1
	 */
	public function mix(self $other, float $share): self
	{
		$mix = static fn(int $own, int $their): int => (int) round($own + ($their - $own) * $share);

		return new self($mix($this->red, $other->red), $mix($this->green, $other->green), $mix($this->blue, $other->blue));
	}

	/**
	 * The contrast of the WCAG: 1 (the same) to 21 (black and white).
	 */
	public function contrastTo(self $other): float
	{
		$own   = $this->luminance();
		$their = $other->luminance();

		return (max($own, $their) + 0.05) / (min($own, $their) + 0.05);
	}

	/**
	 * Black or white, whatever is easier to read on this color.
	 */
	public function textColor(): self
	{
		return $this->contrastTo(self::white()) >= $this->contrastTo(self::black()) ? self::white() : self::black();
	}

	/**
	 * This color, or as much of white in it as it needs to stand out from a dark background.
	 */
	public function lightenFor(self $background, float $contrast): self
	{
		for ($percent = 0; $percent < 100; $percent += 5)
		{
			$color = $this->mix(self::white(), $percent / 100);
			if ($color->contrastTo($background) >= $contrast)
				return $color;
		}

		return self::white();
	}

	private function luminance(): float
	{
		$linear = static function (int $channel): float
		{
			$value = $channel / 255;
			return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
		};

		return 0.2126 * $linear($this->red) + 0.7152 * $linear($this->green) + 0.0722 * $linear($this->blue);
	}
}
