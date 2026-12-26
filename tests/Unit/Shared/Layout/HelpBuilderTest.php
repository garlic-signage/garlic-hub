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

use App\Framework\Localization\Locales\Locales;
use App\Framework\Localization\Translate\Translator;
use App\Shared\Layout\HelpBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class HelpBuilderTest extends TestCase
{
	private string $directory;

	protected function setUp(): void
	{
		parent::setUp();
		$this->directory = sys_get_temp_dir() . '/help_' . uniqid();
		mkdir($this->directory . '/en/help', 0777, true);
		mkdir($this->directory . '/de/help', 0777, true);
		file_put_contents($this->directory . '/en/help/player.html', 'english');
		file_put_contents($this->directory . '/en/secret.html', 'secret');
	}

	protected function tearDown(): void
	{
		foreach (['/en/help/player.html', '/en/help/templates.html', '/de/help/player.html', '/en/secret.html'] as $file)
		{
			if (is_file($this->directory . $file))
				unlink($this->directory . $file);
		}
		foreach (['/en/help', '/de/help', '/en', '/de', ''] as $directory)
			rmdir($this->directory . $directory);
		parent::tearDown();
	}

	private function createBuilder(string $language): HelpBuilder
	{
		$locales = $this->createStub(Locales::class);
		$locales->method('getLanguageCode')->willReturn($language);
		$translator = $this->createStub(Translator::class);
		$translator->method('translate')->willReturnCallback(static fn(string $key, string $module): string => $module . '.' . $key);

		return new HelpBuilder($this->directory, $locales, $translator);
	}

	#[Group('units')]
	public function testTheEnglishHelpIsShownWithoutATranslation(): void
	{
		static::assertSame(
			[['CONTENT' => 'english', 'LANGUAGE' => 'en', 'TOPIC' => 'device-management', 'LANG_HELP' => 'menu.help', 'LANG_CLOSE' => 'main.close']],
			$this->createBuilder('de')->build('/player/device-management/5', 'Garlic-Hub')
		);
	}

	#[Group('units')]
	public function testTheHelpInTheLanguageOfTheUserComesFirst(): void
	{
		file_put_contents($this->directory . '/de/help/player.html', 'deutsch');

		$help = $this->createBuilder('de')->build('/player', 'Garlic-Hub');

		static::assertSame(['deutsch', 'de', ''], [$help[0]['CONTENT'], $help[0]['LANGUAGE'], $help[0]['TOPIC']]);
	}

	#[Group('units')]
	public function testTheTemplateEditorOfAPlaylistHasTheHelpOfTheTemplates(): void
	{
		file_put_contents($this->directory . '/en/help/templates.html', 'templates');

		$help = $this->createBuilder('en')->build('/playlist-item/composer/5', 'Garlic-Hub');

		static::assertSame(['templates', 'composer'], [$help[0]['CONTENT'], $help[0]['TOPIC']]);
	}

	#[Group('units')]
	public function testTheProductNameIsInTheTextAndCanNotAddMarkup(): void
	{
		file_put_contents($this->directory . '/en/help/player.html', '<p>{PRODUCT_NAME} and {PRODUCT_NAME}</p>');

		static::assertSame('<p>A&lt;b&gt; &amp; Co and A&lt;b&gt; &amp; Co</p>', $this->createBuilder('en')->build('/player', 'A<b> & Co')[0]['CONTENT']);
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function topics(): array
	{
		return [
			'overview'         => ['/player/', ''],
			'an id'            => ['/player/5', ''],
			'with a hyphen'    => ['/player/master-data/5', 'master-data'],
			'without an id'    => ['/player/reports', 'reports'],
		];
	}

	#[Group('units')]
	#[DataProvider('topics')]
	public function testTheSecondPartOfThePathIsTheTopic(string $path, string $topic): void
	{
		static::assertSame($topic, $this->createBuilder('en')->build($path, 'Garlic-Hub')[0]['TOPIC']);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function pagesWithoutHelp(): array
	{
		return ['start' => ['/'], 'no path' => [''], 'no file' => ['/playlists'], 'other directory' => ['/../secret'], 'longer name' => ['/player.html']];
	}

	#[Group('units')]
	#[DataProvider('pagesWithoutHelp')]
	public function testAPageWithoutAFileHasNoHelp(string $path): void
	{
		static::assertSame([], $this->createBuilder('en')->build($path, 'Garlic-Hub'));
	}
}
