<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

namespace Tests\Integration\Shared\Layout;

use App\Framework\Config\Config;
use App\Framework\Http\Session;
use App\Framework\Localization\Locales\Locales;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Security\CsrfToken;
use App\Shared\Branding\BrandingService;
use App\Shared\Layout\FlashMessagesBuilder;
use App\Shared\Layout\HelpBuilder;
use App\Shared\Layout\LanguageSelectBuilder;
use App\Shared\Layout\LayoutDataProvider;
use App\Shared\Layout\MainMenuBuilder;
use App\Shared\Layout\UserMenuBuilder;
use App\Framework\System\SelfUpdate;
use DI\Container;
use App\Shared\Layout\AdministrationLinks;
use App\Shared\Layout\AdministrationMenuBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Slim\Flash\Messages;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\Integration\Support\ContainerTestCase;

/**
 * What every page gets for its layout: menus, language switch, messages, the CSRF token and the texts of the footer.
 * Users: 1 admin (module admin), 2 anna and 3 bernd without rights.
 */
#[Group('acl')]
class LayoutDataProviderTest extends ContainerTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('acl/users.sql');
	}

	/**
	 * @return array<string,mixed>
	 */
	private function layout(string $path = '/'): array
	{
		return $this->container->get(LayoutDataProvider::class)->collect((new ServerRequestFactory())->createServerRequest('GET', $path));
	}

	public function testAGuestGetsTheLoginAndNoUserMenu(): void
	{
		$data = $this->layout();

		static::assertSame([['URL' => '/login', 'LANG_MENU_POINT' => 'Login', 'ACTIVE' => '']], $data['main_menu']);
		static::assertSame([], $data['user_menu']);
		static::assertSame([], $data['messages']);
	}

	public function testAUserGetsTheMenuOfTheModulesAndHerOwnName(): void
	{
		$this->actingAs(2);

		$data = $this->layout();

		static::assertSame(['/player', '/playlists', '/mediapool'], array_column($data['main_menu'], 'URL'));
		static::assertSame('anna', $data['user_menu'][0]['USERNAME']);
		static::assertSame([], $data['user_menu'][0]['has_user_access']);
	}

	public function testTheUserMenuHasItsTexts(): void
	{
		$this->actingAs(2);

		static::assertSame(
			['LANG_LOGIN_AS' => 'Logged in as', 'USERNAME' => 'anna', 'has_user_access' => [], 'LANG_MANAGE_ACCOUNT' => 'My account', 'LANG_LOGOUT' => 'Logout'],
			$this->layout()['user_menu'][0]
		);
	}

	/**
	 * A session user without id gets no administration: also not the one of the admin, user 1.
	 */
	public function testAUserWithoutIdGetsNoAdministration(): void
	{
		$this->container->get(Session::class)->set('user', ['username' => 'nobody']);

		static::assertSame([], $this->layout()['user_menu'][0]['has_user_access']);
	}

	public function testTheAdminGetsTheSettingsAndTheAdministration(): void
	{
		$this->actingAs(1);

		$access = $this->layout()['user_menu'][0]['has_user_access'];

		static::assertSame(['/system/settings', '/users'], array_column($access, 'LINK_USER_ACCESS'));
		static::assertSame(['System settings', 'Administration'], array_column($access, 'LANG_USER_ACCESS'));
		static::assertSame(['/users', '/users/sso', '/users/llm', '/templates', '/system/design', '/system/audit', '/system/logs'], array_column($this->container->get(AdministrationLinks::class)->build(1), 'LINK'));
	}

	/**
	 * @return array<string,array{list<array{string,int}>,list<string>,list<string>}> the rights of the user (module and bits),
	 *         the links of the user menu and the areas of the administration
	 */
	public static function rights(): array
	{
		return [
			'sub admin of the users'     => [[['users', 1]], ['/users'], ['/users']],
			// the providers belong to the company
			'module admin of the users'  => [[['users', 2]], ['/users'], ['/users', '/users/sso', '/users/llm']],
			'sub admin of the templates' => [[['templates', 4]], ['/templates'], ['/templates']],
			'module admin of templates'  => [[['templates', 8]], ['/templates'], ['/templates']],
			'both'                       => [[['users', 1], ['templates', 8]], ['/users'], ['/users', '/templates']],
			'editor of the templates'    => [[['templates', 2]], [], []],
			'a player admin'             => [[['player', 8]], [], []],
			// only the module admin of system changes the settings, of every module
			'module admin of mediapool'  => [[['mediapool', 8]], [], []],
			'module admin of system'     => [[['system', 8]], ['/system/settings', '/system/design'], ['/system/design', '/system/audit', '/system/logs']],
		];
	}

	/**
	 * @param list<array{string,int}> $rights
	 * @param list<string> $links
	 * @param list<string> $areas
	 */
	#[DataProvider('rights')]
	public function testTheLinksAreThoseOfTheModulesTheUserAdministrates(array $rights, array $links, array $areas): void
	{
		foreach ($rights as [$module, $bits])
			$this->connection->executeStatement('INSERT INTO user_acl (UID, acl, module) VALUES (2, ?, ?)', [$bits, $module]);
		$this->actingAs(2);

		static::assertSame($links, array_column($this->layout()['user_menu'][0]['has_user_access'], 'LINK_USER_ACCESS'));
		static::assertSame($areas, array_column($this->container->get(AdministrationLinks::class)->build(2), 'LINK'));
	}

	/**
	 * @return array<string,array{string,string}> the path and the marked area, '' without tabs
	 */
	public static function administrationPages(): array
	{
		return [
			'the users'            => ['/users', '/users'],
			'a user'               => ['/users/edit/2', '/users'],
			'an area below users'  => ['/users/llm', '/users/llm'],
			'a provider'           => ['/users/sso/new', '/users/sso'],
			'the templates'        => ['/templates/settings/canvas', '/templates'],
			'the design'           => ['/system/design', '/system/design'],
			'the template editor'  => ['/templates/composer/1', ''],
			'the settings'         => ['/system/settings', ''],
			'another module'       => ['/playlists', ''],
			'only the same prefix' => ['/usersx', ''],
		];
	}

	#[DataProvider('administrationPages')]
	public function testTheAdministrationHasTabsWithTheCurrentArea(string $path, string $active): void
	{
		$this->actingAs(1);

		$menu = $this->layout($path)['administration_menu'];

		if ($active === '')
		{
			static::assertSame([], $menu);
			return;
		}
		static::assertSame('Administration', $menu[0]['LANG_ADMINISTRATION']);
		static::assertSame(['Users', 'SSO providers', 'LLM / Models', 'Templates', 'Branding', 'Audit log', 'Logs'], array_column($menu[0]['areas'], 'LANG_MENU_POINT'));
		static::assertSame([$active], array_column(array_filter($menu[0]['areas'], static fn(array $area): bool => $area['is_active']), 'URL'));
	}

	public function testAGuestHasNoTabs(): void
	{
		static::assertSame([], $this->layout('/users')['administration_menu']);
	}

	/**
	 * @return array<string,array{list<array{string,int}>,string,list<string>}> the rights (module and bits), the path and the areas
	 */
	public static function tabRights(): array
	{
		return [
			'no rights'               => [[], '/users', []],
			'a single area'           => [[['users', 1]], '/users', ['/users']],
			'two areas'               => [[['users', 1], ['templates', 8]], '/users', ['/users', '/templates']],
			'a page of another admin' => [[['users', 1], ['templates', 8]], '/system/audit', []],
		];
	}

	/**
	 * @param list<array{string,int}> $rights
	 * @param list<string> $areas
	 */
	#[DataProvider('tabRights')]
	public function testTheTabsAreOnlyTheAreasOfTheUser(array $rights, string $path, array $areas): void
	{
		foreach ($rights as [$module, $bits])
			$this->connection->executeStatement('INSERT INTO user_acl (UID, acl, module) VALUES (2, ?, ?)', [$bits, $module]);
		$this->actingAs(2);

		static::assertSame($areas, array_column($this->layout($path)['administration_menu'][0]['areas'] ?? [], 'URL'));
	}

	public function testTheModuleAdminOfSystemGetsTheUpdateWhereTheUpdaterIsInstalled(): void
	{
		$dir = sys_get_temp_dir() . '/garlic-update-links-' . bin2hex(random_bytes(4));
		mkdir($dir);
		static::assertInstanceOf(Container::class, $this->container);
		$this->container->set(SelfUpdate::class, new SelfUpdate(true, $dir));
		$this->connection->executeStatement('INSERT INTO user_acl (UID, acl, module) VALUES (2, 8, ?)', ['system']);
		$this->actingAs(2);

		try
		{
			static::assertSame(['/system/design', '/system/audit', '/system/logs', '/system/update'], array_column($this->container->get(AdministrationLinks::class)->build(2), 'LINK'));
		}
		finally
		{
			rmdir($dir);
		}
	}

	public function testTheLanguageSwitchOffersTheLanguagesWhichAreTranslated(): void
	{
		$select = $this->layout()['language_select'];

		static::assertContains('en_US', array_column($select, 'LOCALE_LONG'));
		static::assertContains('de_DE', array_column($select, 'LOCALE_LONG'));
		$german = $select[array_search('de_DE', array_column($select, 'LOCALE_LONG'), true)];
		static::assertSame(['de_DE', 'de', 'German'], [$german['LOCALE_LONG'], $german['LOCALE_SMALL'], $german['LANGUAGE_NAME']]);
	}

	public function testTheLayoutFollowsTheLanguageOfTheUser(): void
	{
		$this->actingAs(3);
		// the login stores the language, the middleware of the application sets it
		$this->container->get(Session::class)->set('locale', 'de_DE');
		$this->container->get(Locales::class)->determineCurrentLocale();

		$data = $this->layout();

		static::assertSame(['de', 'DE', 'ltr'], [$data['CURRENT_LOCALE_LOWER'], $data['CURRENT_LOCALE_UPPER'], $data['CURRENT_TEXT_DIRECTION']]);
		static::assertSame($this->container->get(Translator::class)->translate('privacy', 'menu'), $data['LANG_PRIVACY']);
		static::assertNotSame('Privacy', $data['LANG_PRIVACY']);
	}

	public function testTheMessagesOfTheRequestAreShownWithTheirType(): void
	{
		$flash = $this->container->get(Messages::class);
		$flash->addMessageNow('success', 'Saved');
		$flash->addMessageNow('error', 'Not saved');
		$flash->addMessageNow('error', 'Really not');

		static::assertSame(
			[
				['MESSAGE_TYPE' => 'error', 'has_close_button' => true, 'MESSAGE_TEXT' => 'Not saved'],
				['MESSAGE_TYPE' => 'error', 'has_close_button' => true, 'MESSAGE_TEXT' => 'Really not'],
				['MESSAGE_TYPE' => 'success', 'has_close_button' => false, 'MESSAGE_TEXT' => 'Saved'],
			],
			$this->layout()['messages']
		);
	}

	public function testEveryPageGetsTheCsrfTokenAndTheTextsOfTheFooter(): void
	{
		$data = $this->layout();

		static::assertSame($this->container->get(CsrfToken::class)->getToken(), $data['CSRF_TOKEN']);
		static::assertNotSame('', $data['CSRF_TOKEN']);
		foreach (['LANG_LEGAL_NOTICE', 'LANG_PRIVACY', 'LANG_TERMS'] as $key)
			static::assertNotSame('', $data[$key], $key);
	}

	public function testTheNumbersOfTheRequestAreOnlyForTheSystemAdmin(): void
	{
		static::assertArrayNotHasKey('EXECUTION_TIME', $this->layout());
		$this->actingAs(2);
		static::assertArrayNotHasKey('EXECUTION_TIME', $this->layout());

		$this->actingAs(1);
		$data = $this->container->get(LayoutDataProvider::class)->collect((new ServerRequestFactory())->createServerRequest('GET', '/')->withAttribute('start_time', microtime(true) - 1.0)->withAttribute('start_memory', 0));

		static::assertMatchesRegularExpression('/^1\.\d{6}sec$/', $data['EXECUTION_TIME']);
		static::assertMatchesRegularExpression('/^[\d.]+ KB$/', $data['MEMORY_USAGE']);
		static::assertMatchesRegularExpression('/^[\d.]+ KB$/', $data['PEAK_MEMORY_USAGE']);
	}

	public function testInDevEveryoneGetsTheNumbersOfTheRequest(): void
	{
		$config = $this->createStub(Config::class);
		$config->method('getEnv')->willReturnMap([['APP_ENV', 'dev']]);
		$provider = new LayoutDataProvider(
			$this->container->get(MainMenuBuilder::class),
			$this->container->get(UserMenuBuilder::class),
			$this->container->get(AdministrationMenuBuilder::class),
			$this->container->get(LanguageSelectBuilder::class),
			$this->container->get(FlashMessagesBuilder::class),
			$this->createStub(HelpBuilder::class),
			$this->container->get(CsrfToken::class),
			$this->container->get(Locales::class),
			$this->container->get(Translator::class),
			$config,
			$this->container->get(BrandingService::class),
			static fn(): bool => false
		);

		$data = $provider->collect((new ServerRequestFactory())->createServerRequest('GET', '/'));

		static::assertArrayHasKey('EXECUTION_TIME', $data);
	}
}
