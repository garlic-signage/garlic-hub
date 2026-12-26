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
 * The stylesheet of the design page: overwrites variables of public/css/theme-vars.css, nothing else. What the admin did
 * not change is not in it, so it follows the defaults of an update.
 */
final readonly class BrandingStylesheet
{
	/** Count it up when build() gives something else for the same values: the stylesheets are written again then. */
	public const int VERSION = 1;

	/** the colors an admin may change, with the defaults of theme-vars.css */
	public const array COLORS = [
		'accent_color'    => '#007a50',
		'secondary_color' => '#007a50',
		'link_color'      => '#066b6c'
	];

	/** --gh-surface-color of the dark mode */
	private const string DARK_SURFACE = '#1e242a';

	/**
	 * @param array<string,string> $colors the changed ones as #rrggbb, by the keys of COLORS
	 * @param string $logoUrl '' for the logo of garlic-hub
	 */
	public function build(array $colors, string $logoUrl): string
	{
		$light = $this->variables($colors, false);
		$dark  = $this->variables($colors, true);
		if ($logoUrl !== '')
			$light['logo'] = 'url("' . $logoUrl . '")';

		$css = $this->root($light, '');
		// the logo of garlic-hub is brightened in the dark mode, the one of an admin keeps its colors
		$darkRules = $this->root($dark, "\t") . ($logoUrl !== '' ? "\timg.logo {filter: none;}\n" : '');
		if ($darkRules !== '')
			$css .= "@media (prefers-color-scheme: dark)\n{\n" . $darkRules . "}\n";

		return $css;
	}

	/**
	 * @param array<string,string> $colors
	 * @return array<string,string> name without --gh- => value
	 */
	private function variables(array $colors, bool $isDark): array
	{
		$variables = [];
		$accent    = $this->color($colors, 'accent_color', $isDark, 3.0);
		if ($accent !== null)
		{
			$text       = $accent->textColor();
			// away from the text, so it stays readable
			$variables += [
				'primary-color'      => $accent->toHex(),
				'accent-color'       => $accent->toHex(),
				'accent-hover-color' => $accent->mix($text->toHex() === '#ffffff' ? Color::black() : Color::white(), 0.2)->toHex(),
				'on-accent-color'    => $text->toHex()
			];
		}

		$secondary = $this->color($colors, 'secondary_color', $isDark, 3.0);
		if ($secondary !== null)
			$variables += [
				'secondary-color'    => $secondary->toHex(),
				'on-secondary-color' => $secondary->textColor()->toHex(),
				'third-color'        => $secondary->toRgba('0.32'),
				'primary-bgcolor'    => $secondary->toRgba($isDark ? '0.12' : '0.05')
			];

		$link = $this->color($colors, 'link_color', $isDark, 4.5);
		if ($link !== null)
			$variables['link-text-color'] = $link->toHex();

		return $variables;
	}

	/**
	 * @param array<string,string> $colors
	 */
	private function color(array $colors, string $name, bool $isDark, float $contrast): ?Color
	{
		$color   = Color::fromHex($colors[$name] ?? '');
		$surface = Color::fromHex(self::DARK_SURFACE);

		return $isDark && $surface !== null ? $color?->lightenFor($surface, $contrast) : $color;
	}

	/**
	 * @param array<string,string> $variables
	 */
	private function root(array $variables, string $indent): string
	{
		if ($variables === [])
			return '';

		$css = $indent . ":root\n" . $indent . "{\n";
		foreach ($variables as $name => $value)
			$css .= $indent . "\t--gh-" . $name . ': ' . $value . ";\n";

		return $css . $indent . "}\n";
	}
}
