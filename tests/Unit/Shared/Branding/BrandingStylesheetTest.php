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

use App\Shared\Branding\BrandingStylesheet;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class BrandingStylesheetTest extends TestCase
{
	#[Group('units')]
	public function testWithoutAChangeTheStylesheetIsEmpty(): void
	{
		static::assertSame('', new BrandingStylesheet()->build(['accent_color' => '', 'secondary_color' => '', 'link_color' => ''], ''));
	}

	#[Group('units')]
	public function testOnlyTheVariablesOfTheChangedColorAreOverwritten(): void
	{
		static::assertSame(
			":root\n{\n\t--gh-link-text-color: #ffdd00;\n}\n@media (prefers-color-scheme: dark)\n{\n\t:root\n\t{\n\t\t--gh-link-text-color: #ffdd00;\n\t}\n}\n",
			new BrandingStylesheet()->build(['link_color' => '#ffdd00'], '')
		);
	}

	#[Group('units')]
	public function testTheTextAndTheHoverFollowTheAccentColor(): void
	{
		$css = new BrandingStylesheet()->build(['accent_color' => '#ffdd00'], '');
		static::assertStringContainsString("--gh-accent-hover-color: #ffe433;\n\t--gh-on-accent-color: #000000;", $css);

		$css = new BrandingStylesheet()->build(['accent_color' => '#800000'], '');
		static::assertStringContainsString("--gh-accent-hover-color: #660000;\n\t--gh-on-accent-color: #ffffff;", $css);
	}

	#[Group('units')]
	public function testAnOwnLogoKeepsItsColorsInTheDarkMode(): void
	{
		static::assertSame(
			":root\n{\n\t--gh-logo: url(\"/var/branding/logo-1.png\");\n}\n@media (prefers-color-scheme: dark)\n{\n\timg.logo {filter: none;}\n}\n",
			new BrandingStylesheet()->build([], '/var/branding/logo-1.png')
		);
	}

	/**
	 * The stylesheet of the design overwrites variables: one which does not exist (renamed) would do nothing.
	 */
	#[Group('units')]
	public function testTheVariablesAndTheDefaultsAreThoseOfTheTheme(): void
	{
		$theme = (string) file_get_contents(dirname(__DIR__, 4) . '/public/css/theme-vars.css');
		preg_match_all('/--gh-[a-z-]+(?=:)/', new BrandingStylesheet()->build(array_fill_keys(array_keys(BrandingStylesheet::COLORS), '#112233'), '/logo.png'), $matches);
		static::assertGreaterThan(8, count(array_unique($matches[0])));
		foreach (array_unique($matches[0]) as $variable)
			static::assertStringContainsString($variable . ':', $theme);

		foreach (['accent_color' => 'accent-color', 'secondary_color' => 'secondary-color', 'link_color' => 'link-text-color'] as $name => $variable)
			static::assertMatchesRegularExpression('/^    --gh-' . $variable . ': ' . BrandingStylesheet::COLORS[$name] . ';/m', $theme);
		static::assertSame(1, preg_match('/^        --gh-surface-color: #1e242a;/m', $theme), 'The dark surface of BrandingStylesheet is the one of the theme.');
	}
}
