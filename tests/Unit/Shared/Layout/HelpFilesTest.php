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

namespace Tests\Unit\Shared\Layout;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A translated help has the sections and links of the English one: without its id a section would not open.
 */
class HelpFilesTest extends TestCase
{
	/**
	 * @return array<string,array{string,string}>
	 */
	public static function translations(): array
	{
		$directory = dirname(__DIR__, 4) . '/translations';
		$files     = [];
		foreach (glob($directory . '/*/help/*.html') ?: [] as $file)
			$files[substr($file, strlen($directory) + 1)] = [$file, $directory . '/en/help/' . basename($file)];

		return $files;
	}

	#[Group('units')]
	#[DataProvider('translations')]
	public function testATranslationHasTheSectionsAndLinksOfTheEnglishHelp(string $file, string $english): void
	{
		static::assertFileExists($english);
		static::assertSame(self::sections($english), self::sections($file));
	}

	#[Group('units')]
	public function testTheHelpHasThePlaceholderOfTheProductName(): void
	{
		foreach (self::translations() as [$file])
			static::assertDoesNotMatchRegularExpression('#(?<!/)garlic-hub#i', (string) file_get_contents($file), 'Only the address of the documentation has the real name: ' . $file);
	}

	/**
	 * @return list<string>
	 */
	private static function sections(string $file): array
	{
		preg_match_all('/<(h[1-3](?: id="[^"]+")?|a href="[^"]+"[^>]*)>/', (string) file_get_contents($file), $matches);

		return $matches[1];
	}
}
