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

use App\Framework\Exceptions\CoreException;
use Imagick;
use ImagickDraw;
use ImagickException;

/**
 * The pictures which a player shows while it has nothing to play: always a JPG, every player knows it.
 */
readonly class PlaceholderImage
{
	public const array POSITIONS  = ['top', 'middle', 'bottom'];
	public const array ALIGNMENTS = ['left', 'center', 'right'];

	/** extension => what ImageMagick reads the file as, so it does not guess from the content. No SVG: it could name files of the server */
	public const array FORMATS = ['jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'webp' => 'webp', 'gif' => 'gif'];

	private const string TEMPLATE = __DIR__ . '/../../../resources/branding/placeholder.svg';
	/** the server may have no fonts of its own */
	private const string FONT     = __DIR__ . '/../../../public/fonts/LiberationSans-Bold.ttf';
	/** a screen with 4K */
	private const int MAX_LENGTH  = 3840;

	/**
	 * @return string the JPG
	 * @throws CoreException when the extension is not one of FORMATS
	 * @throws ImagickException when the file is no picture
	 */
	public function convert(string $path, string $extension): string
	{
		$format = self::FORMATS[$extension] ?? throw new CoreException('No placeholder image: ' . $extension);
		$image  = new Imagick();
		// only the first picture of an animation
		$image->readImage($format . ':' . $path . '[0]');
		$image->autoOrient();
		$image->setImageBackgroundColor('#ffffff');
		$image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
		if ($image->getImageWidth() > self::MAX_LENGTH || $image->getImageHeight() > self::MAX_LENGTH)
			$image->thumbnailImage(self::MAX_LENGTH, self::MAX_LENGTH, true);

		return $this->toJpeg($image);
	}

	/**
	 * The text is in a box which is a little transparent, so it is readable on every picture. The preview of the design
	 * page has the same measures: public/js/system/design/PlayerIdPreview.js.
	 *
	 * @param string $background the path of a JPG
	 * @param string $position one of POSITIONS
	 * @param string $alignment one of ALIGNMENTS
	 * @param string $color #rrggbb
	 * @return string the JPG
	 * @throws CoreException
	 * @throws ImagickException
	 */
	public function withText(string $background, string $text, string $position, string $alignment, string $color): string
	{
		$size     = @getimagesize($background);
		$template = @file_get_contents(self::TEMPLATE);
		if ($size === false || $template === false)
			throw new CoreException('The placeholder image can not be created of ' . $background);

		[$width, $height] = $size;
		$font             = (string) realpath(self::FONT);
		$textSize         = min($width, $height) * 0.074;
		$boxWidth         = $this->measure($text, $font, $textSize) + 0.8 * $textSize;
		$boxHeight        = 1.3 * $textSize;
		// a TV may cut the edges off
		$margin           = min($width, $height) * 0.05;
		$x                = match ($alignment) {'left' => $margin, 'right' => $width - $margin - $boxWidth, default => ($width - $boxWidth) / 2};
		$y                = match ($position) {'top' => $margin, 'middle' => ($height - $boxHeight) / 2, default => $height - $margin - $boxHeight};
		$number           = static fn(float $value): string => number_format($value, 1, '.', '');
		$escape           = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_XML1);

		$image = new Imagick();
		$image->setFont($font);
		$image->readImageBlob(strtr($template, [
			'{WIDTH}'                 => (string) $width,
			'{HEIGHT}'                => (string) $height,
			'{BACKGROUND_IMAGE_PATH}' => $escape($background),
			'{BOX_X}'                 => $number($x),
			'{BOX_Y}'                 => $number($y),
			'{BOX_WIDTH}'             => $number($boxWidth),
			'{BOX_HEIGHT}'            => $number($boxHeight),
			'{BOX_RADIUS}'            => $number(0.2 * $textSize),
			// ImageMagick ignores fill-opacity
			'{BOX_COLOR}'             => (Color::fromHex($color)?->textColor() ?? Color::white())->toRgba('0.6'),
			'{TEXT}'                  => $escape($text),
			'{TEXT_X}'                => $number($x + $boxWidth / 2),
			// half of the height of a capital letter below the middle
			'{TEXT_Y}'                => $number($y + $boxHeight / 2 + 0.36 * $textSize),
			'{TEXT_SIZE}'             => $number($textSize),
			'{TEXT_COLOR}'            => $escape($color)
		]));

		return $this->toJpeg($image);
	}

	/**
	 * @return float the width of the text
	 * @throws ImagickException
	 */
	private function measure(string $text, string $font, float $textSize): float
	{
		$draw = new ImagickDraw();
		$draw->setFont($font);
		$draw->setFontSize($textSize);

		return (float) new Imagick()->queryFontMetrics($draw, $text)['textWidth'];
	}

	/**
	 * @throws ImagickException
	 */
	private function toJpeg(Imagick $image): string
	{
		$image->stripImage();
		$image->setImageFormat('jpeg');
		$image->setImageCompressionQuality(88);

		return $image->getImageBlob();
	}
}
