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

/**
 * What an admin changed in the design: branding.json, beside the other changed settings in var/settings.
 *
 * @phpstan-type Branding array{revision:int, product_name:string, accent_color:string, secondary_color:string, link_color:string, logo:string, favicon:string, unreleased:string, no_playlist:string, show_player_id:bool, text_position:string, text_align:string, text_color:string}
 */
readonly class BrandingStore
{
	/** without control characters */
	public const string NAME_PATTERN = '/^\P{C}{1,50}$/uD';

	/**
	 * product_name '' for the one of the installation, colors as #rrggbb, the pictures as file names, '' for the one of
	 * garlic-hub. unreleased and no_playlist are the pictures of the players, the text on them is the id of the player
	 */
	public const array DEFAULTS = ['revision' => 0, 'product_name' => '', 'accent_color' => '', 'secondary_color' => '', 'link_color' => '', 'logo' => '', 'favicon' => '',
		'unreleased' => '', 'no_playlist' => '', 'show_player_id' => false, 'text_position' => 'bottom', 'text_align' => 'center', 'text_color' => '#03393a'];

	private string $file;

	public function __construct(string $directory)
	{
		$this->file = $directory . '/branding.json';
	}

	/**
	 * The values get into the stylesheet and the pages: one which was written by hand and is invalid counts as not changed.
	 *
	 * @return Branding|null null while the design is the one of garlic-hub
	 */
	public function load(): ?array
	{
		$values = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
		if (!is_array($values))
			return null;

		$text = static fn(string $name, string $pattern): string => is_string($values[$name] ?? null) && preg_match($pattern, $values[$name]) === 1 ? $values[$name] : '';

		return [
			'revision'        => is_int($values['revision'] ?? null) ? $values['revision'] : 0,
			'product_name'    => $text('product_name', self::NAME_PATTERN),
			'accent_color'    => $text('accent_color', '/^#[0-9a-f]{6}$/D'),
			'secondary_color' => $text('secondary_color', '/^#[0-9a-f]{6}$/D'),
			'link_color'      => $text('link_color', '/^#[0-9a-f]{6}$/D'),
			'logo'            => $text('logo', '/^logo-\d+\.[a-z]+$/D'),
			'favicon'         => $text('favicon', '/^favicon-\d+\.[a-z]+$/D'),
			'unreleased'      => $text('unreleased', '/^unreleased-\d+\.jpg$/D'),
			'no_playlist'     => $text('no_playlist', '/^no_playlist-\d+\.jpg$/D'),
			'show_player_id'  => ($values['show_player_id'] ?? false) === true,
			'text_position'   => in_array($values['text_position'] ?? null, PlaceholderImage::POSITIONS, true) ? $values['text_position'] : self::DEFAULTS['text_position'],
			'text_align'      => in_array($values['text_align'] ?? null, PlaceholderImage::ALIGNMENTS, true) ? $values['text_align'] : self::DEFAULTS['text_align'],
			'text_color'      => $text('text_color', '/^#[0-9a-f]{6}$/D') ?: self::DEFAULTS['text_color']
		];
	}

	/**
	 * Written to a temporary file and renamed: a page never reads half a file.
	 *
	 * @param Branding $branding
	 * @throws CoreException
	 */
	public function save(array $branding): void
	{
		$content   = json_encode($branding, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
		$directory = dirname($this->file);
		$temporary = $this->file . '.' . bin2hex(random_bytes(4)) . '.tmp';
		if ((!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory))
			|| @file_put_contents($temporary, $content) !== strlen($content)
			|| !@rename($temporary, $this->file))
		{
			@unlink($temporary);
			throw new CoreException('The design is not writable: ' . $this->file);
		}
	}
}
