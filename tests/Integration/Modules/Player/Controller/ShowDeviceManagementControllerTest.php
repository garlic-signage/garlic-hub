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

namespace Tests\Integration\Modules\Player\Controller;

use App\Framework\Config\Config;
use App\Framework\Helper\Serialization;
use App\Framework\Localization\Translate\Translator;
use App\Framework\TemplateEngine\AdapterInterface;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Controller\ShowDeviceManagementController;
use App\Modules\Player\Helper\DeviceManagement\Orchestrator;
use App\Modules\Player\Helper\DeviceManagement\TemplatePreparer;
use App\Modules\Player\IndexCreation\FetchedIndex;
use App\Modules\Player\IndexCreation\IndexFile;
use App\Modules\Player\Services\PlayerDeviceManagementService;
use App\Shared\Firmware\FirmwareProvider;
use App\Shared\Settings\SettingsService;
use DI\Container;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;

/**
 * The page /player/device-management/{id} with the name and the refresh, the commands, the configuration, the reports and the connectivity of a player. The forms are
 * shown and stored through the real validation and the database.
 */
#[Group('acl')]
class ShowDeviceManagementControllerTest extends PlayerControllerTestCase
{
	private const string SUPERVISED = "model = 6, firmware = 'garlic-android/v2.0.0-devLphilips-FB01.09'";
	private const array CONFIGURATION = [
		'content_url'  => 'https://hub.example.com/smil-index?owner_id=3&x=1',
		'volume'       => '0',
		'brightness'   => '80',
		'rotation'     => '90',
		'standby_mode' => 'deep',
		'reboot_time'  => '03:30',
		'reboot_days'  => ['monday', 'sunday'],
	];

	private ShowDeviceManagementController $controller;

	protected function setUp(): void
	{
		parent::setUp();
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '1', 'Reports.server' => 'internal']);
		$this->controller = $this->container->get(ShowDeviceManagementController::class);
	}

	private function show(int|string $playerId): ResponseInterface
	{
		return $this->controller->show($this->request('GET', '/player/device-management/' . $playerId), $this->newResponse(), ['player_id' => (string) $playerId]);
	}

	/**
	 * @param array<string,mixed> $body
	 */
	private function store(array $body): ResponseInterface
	{
		return $this->controller->storeConnectivity($this->request('POST', '/player/device-management/connectivity', $body), $this->newResponse());
	}

	/**
	 * @return list<string>
	 */
	private function flash(string $type): array
	{
		/** @var array<string,list<string>> $flash */
		$flash = $_SESSION['slimFlash'] ?? [];

		return $flash[$type] ?? [];
	}

	private function page(ResponseInterface $response): PageResponse
	{
		static::assertInstanceOf(PageResponse::class, $response);

		return $response;
	}

	/**
	 * @return array<string,string> the html of the fields of the form by their names
	 */
	private function fields(PageResponse $page): array
	{
		$fields = [];
		$data   = $page->getTemplateData();
		foreach (array_merge(array_column($data['form_element'], 'HTML_ELEMENT'), array_column($data['element_hidden'], 'HIDDEN_HTML_ELEMENT')) as $html)
		{
			if (preg_match('/name="([^"]+)"/', $html, $match) === 1)
				$fields[$match[1]] = $html;
		}

		return $fields;
	}

	private function assertRedirect(ResponseInterface $response, string $location): void
	{
		static::assertSame(302, $response->getStatusCode());
		static::assertSame($location, $response->getHeaderLine('Location'));
	}

	public function testTheFormShowsTheNetworkSettingsOfThePlayer(): void
	{
		$this->setPlayer(3, 'is_intranet = 1, api_endpoint = ?', 'http://10.0.0.7:8080/v2');
		$this->actingAs(1);

		$page = $this->page($this->show(3));

		static::assertSame('player/device-management', $page->getTemplate());
		static::assertSame('/player/device-management/connectivity#connectivity', $page->getTemplateData()['FORM_ACTION']);
		static::assertStringContainsString('Bernds Player', $page->getTemplateData()['LANG_PAGE_HEADER']);
		$fields = $this->fields($page);
		static::assertEqualsCanonicalizing(['api_endpoint', 'is_intranet', 'player_id', 'csrf_token'], array_keys($fields));
		static::assertStringContainsString('value="http://10.0.0.7:8080/v2"', $fields['api_endpoint']);
		static::assertStringContainsString('checked', $fields['is_intranet']);
		static::assertStringContainsString('value="3"', $fields['player_id']);
	}

	public function testTheTabWithTheIndexShowsWhatThePlayerFetched(): void
	{
		$directory = sys_get_temp_dir() . '/garlic-fetched-index-' . bin2hex(random_bytes(4));
		$files     = new Filesystem(new LocalFilesystemAdapter($directory));
		static::assertInstanceOf(Container::class, $this->container);
		$this->container->set(FetchedIndex::class, new FetchedIndex($files, new IndexFile($files, new NullLogger()), $this->container->get(Config::class), new NullLogger()));
		$this->controller = $this->container->make(ShowDeviceManagementController::class, ['templatePreparer' => $this->container->make(TemplatePreparer::class)]);
		$this->setPlayer(3, 'last_access = ?', '2027-01-02 12:30:00');
		$this->actingAs(1);

		try
		{
			static::assertSame([], $this->page($this->show(3))->getTemplateData()['index'][0]['fetched']);

			$files->write('var/smil/indexes/' . $this->playerField(3, 'uuid') . '/fetched.smil', '<smil>the index</smil>');
			$page = $this->page($this->show(3));
			$html = $this->container->get(AdapterInterface::class)->render($page->getTemplate(), $page->getTemplateData());

			static::assertStringContainsString('2027-01-02 12:30:00', $html);
			static::assertStringContainsString('&lt;smil&gt;the index&lt;/smil&gt;', $html);
		}
		finally
		{
			$files->deleteDirectory('var');
			rmdir($directory);
		}
	}

	public function testThePlayerWhichIsNotInTheNetworkHasTheBoxNotChecked(): void
	{
		$this->actingAs(1);

		static::assertStringNotContainsString('checked', $this->fields($this->page($this->show(3)))['is_intranet']);
	}

	/**
	 * @return array<string,array{int,int|string}> the user and the id
	 */
	public static function pagesWhichAreNotAccessible(): array
	{
		return [
			'a player of another user' => [2, 3],
			'an unknown player'        => [1, 999],
			'no id'                    => [1, 0],
			'text'                     => [1, 'abc'],
		];
	}

	#[DataProvider('pagesWhichAreNotAccessible')]
	public function testAPageWhichIsNotAccessibleLeadsBackToTheListWithAMessage(int $user, int|string $playerId): void
	{
		$this->actingAs($user);

		$this->assertRedirect($this->show($playerId), '/player');
		static::assertCount(1, $this->flash('error'));
	}

	public function testTheSettingsAreStored(): void
	{
		$this->actingAs(1);

		$response = $this->store(['player_id' => '3', 'is_intranet' => '1', 'api_endpoint' => 'http://10.0.0.7:8080/v2']);

		$this->assertRedirect($response, '/player/device-management/3#connectivity');
		static::assertSame('http://10.0.0.7:8080/v2', $this->playerField(3, 'api_endpoint'));
		static::assertSame(1, (int) $this->playerField(3, 'is_intranet'));
		static::assertSame([$this->text('connectivity_saved')], $this->flash('success'));
	}

	/**
	 * The device management is for the admins: an editor of a shared player changes none of the forms.
	 */
	public function testAnEditorOfASharedPlayerHasNoAccess(): void
	{
		$this->setPlayer(3, self::SUPERVISED);
		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 2, 'player', AclSections::EDITOR, true);
		$grants->setUnitRole(1, 2, 'player', 3, AclSections::EDITOR);
		$this->actingAs(2);

		$before = $this->connection->fetchAssociative('SELECT * FROM player WHERE player_id = 3');

		$this->assertRedirect($this->show(3), '/player');
		$this->assertRedirect($this->store(['player_id' => '3', 'is_intranet' => '1', 'api_endpoint' => 'http://10.0.0.8:8080/v2']), '/player');
		$this->assertRedirect($this->storeCommands(['player_id' => '3', 'command' => 'reboot']), '/player');
		$this->assertRedirect($this->storeConfiguration(['player_id' => '3'] + self::CONFIGURATION), '/player');
		$this->assertRedirect($this->storeGeneral('Kasse', '600'), '/player');

		static::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM player WHERE player_id = 3'));
	}

	public function testTheBoxWhichIsNotSentMeansNotInTheNetwork(): void
	{
		$this->setPlayer(3, 'is_intranet = 1, api_endpoint = ?', 'http://10.0.0.7:8080/v2');
		$this->actingAs(1);

		$this->store(['player_id' => '3', 'api_endpoint' => 'http://10.0.0.7:8080/v2']);

		static::assertSame(0, (int) $this->playerField(3, 'is_intranet'));
	}

	public function testASaveWithoutChangesIsNoError(): void
	{
		$this->actingAs(1);

		$this->assertRedirect($this->store(['player_id' => '3']), '/player/device-management/3#connectivity');
		static::assertSame([], $this->flash('error'));
	}

	/**
	 * @return array<string,array{array<string,mixed>}>
	 */
	public static function wrongSettings(): array
	{
		return [
			'in the network, without an address' => [['is_intranet' => '1', 'api_endpoint' => '']],
			'a file'                             => [['api_endpoint' => 'file:///etc/passwd']],
			'an address with a user'             => [['api_endpoint' => 'http://admin:secret@10.0.0.7/']],
			'an address with a query'            => [['api_endpoint' => 'http://10.0.0.7/?x=1']],
			'no host'                            => [['is_intranet' => '1', 'api_endpoint' => 'http:///v2']],
		];
	}

	/**
	 * @param array<string,mixed> $settings
	 */
	#[DataProvider('wrongSettings')]
	public function testWrongSettingsShowTheFormAgainAndChangeNothing(array $settings): void
	{
		$this->actingAs(1);
		$before = $this->connection->fetchAssociative('SELECT api_endpoint, is_intranet FROM player WHERE player_id = 3');

		$response = $this->store(['player_id' => '3'] + $settings);

		$page = $this->page($response);
		static::assertSame('player/device-management', $page->getTemplate());
		static::assertSame($before, $this->connection->fetchAssociative('SELECT api_endpoint, is_intranet FROM player WHERE player_id = 3'));
		static::assertStringContainsString('value="3"', $this->fields($page)['player_id']);
		static::assertSame([], $this->flash('success'));
	}

	public function testTheFormAfterAMistakeShowsWhatWasEnteredEscaped(): void
	{
		$this->actingAs(1);

		$page = $this->page($this->store(['player_id' => '3', 'api_endpoint' => 'ftp://"><script>alert(1)</script>']));

		$html = $this->fields($page)['api_endpoint'];
		static::assertStringNotContainsString('<script>', $html);
		static::assertStringContainsString('&lt;script&gt;', $html);
	}

	/**
	 * Input in a form the page never sends: the form is shown again without an error of the server.
	 */
	public function testAnAddressAsAListIsAnEmptyAddress(): void
	{
		$this->actingAs(1);

		$page = $this->page($this->store(['player_id' => '3', 'is_intranet' => '1', 'api_endpoint' => ['http://10.0.0.7']]));

		static::assertStringContainsString('value=""', $this->fields($page)['api_endpoint']);
		static::assertContains($this->text('no_api_endpoint'), $this->container->get(\Slim\Flash\Messages::class)->getMessages()['error'] ?? []);
	}

	/**
	 * @return array<string,array{array<string,mixed>}>
	 */
	public static function noPlayers(): array
	{
		return [
			'nothing'  => [[]],
			'a list'   => [['player_id' => ['3']]],
			'text'     => [['player_id' => 'bernd']],
			'unknown'  => [['player_id' => '999']],
		];
	}

	/**
	 * A list is not taken for the player 1: nothing is stored for a player who is not meant.
	 *
	 * @param array<string,mixed> $body
	 */
	#[DataProvider('noPlayers')]
	public function testAStoreWithoutAUsablePlayerLeadsBackToTheList(array $body): void
	{
		$this->actingAs(1);

		$this->assertRedirect($this->store($body + ['api_endpoint' => 'http://10.0.0.7:8080/v2']), '/player');
		static::assertSame('', $this->playerField(1, 'api_endpoint'));
		static::assertSame('', $this->playerField(3, 'api_endpoint'));
	}

	public function testThePlayerOfAnotherUserIsNotChanged(): void
	{
		$this->actingAs(2);

		$this->assertRedirect($this->store(['player_id' => '3', 'api_endpoint' => 'http://10.0.0.7:8080/v2']), '/player');
		static::assertSame('', $this->playerField(3, 'api_endpoint'));
	}

	public function testARequestWithoutABodyLeadsBackToTheList(): void
	{
		$this->actingAs(1);
		$request = new \Slim\Psr7\Factory\ServerRequestFactory()->createServerRequest('POST', '/player/device-management/connectivity');

		$this->assertRedirect($this->controller->storeConnectivity($request, $this->newResponse()), '/player');
	}

	/**
	 * @param array<string,mixed> $body
	 */
	private function storeCommands(array $body): ResponseInterface
	{
		return $this->controller->storeCommands($this->request('POST', '/player/device-management/commands', $body), $this->newResponse());
	}

	/**
	 * @param array<string,mixed> $body
	 */
	private function storeConfiguration(array $body): ResponseInterface
	{
		return $this->controller->storeConfiguration($this->request('POST', '/player/device-management/configuration', $body), $this->newResponse());
	}

	/**
	 * @param array<string,string> $settings
	 * @return list<string> the values on the device which the page shows
	 */
	private function valuesOnDevice(array $settings): array
	{
		$uuid = '33333333-3333-4333-8333-333333333333';
		$this->setPlayer(3, self::SUPERVISED . ', uuid = ?', $uuid);
		$this->actingAs(1);

		$directory = self::runtimeDir() . '/reports/current';
		if (!is_dir($directory))
			mkdir($directory, 0775, true);
		$file       = $directory . '/system-' . $uuid . '.xml';
		$properties = '';
		foreach ($settings as $name => $value)
			$properties .= '<prop name="' . $name . '" value="' . $value . '"/>';
		file_put_contents($file, '<report><date>2026-12-24T10:00:00Z</date><player id="' . $uuid . '"><systemInfo><configuration><userPref>' . $properties . '</userPref></configuration></systemInfo></player></report>');

		try
		{
			preg_match_all('/<small>[^:]+: ([^<]+)<\/small>/', $this->html($this->show(3)), $found);

			return $found[1];
		}
		finally
		{
			unlink($file);
		}
	}

	public function testTheFieldsShowWhatIsSetOnTheDevice(): void
	{
		$days = $this->container->get(Translator::class)->translateArrayForOptions('weekday_selects', 'main');

		static::assertSame(['https://old.example.com/smil-index', '35%', '80%', '90°', '04:15', $days[2] . ', ' . $days[1]], $this->valuesOnDevice([
			'content.serverUrl' => 'https://old.example.com/smil-index', 'hardware.audioOut.0.masterSoundLevel' => '0.35', 'display.brightness' => '80%',
			'hardware.videoOut.0.rotation' => '90', 'schedule.reboot.time' => '04:15', 'schedule.reboot.days' => 'monday sunday'
		]));
		static::assertSame(['100%', '–'], $this->valuesOnDevice(['hardware.audioOut.0.masterSoundLevel' => '1', 'schedule.reboot.days' => 'none']));
	}

	public function testAnOldReportIsNotShownWithAnExternalServer(): void
	{
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '1', 'Reports.server' => 'external', 'Reports.report_server_url' => 'https://reports.example.com', 'Reports.report_api_url' => 'https://reports.example.com', 'Reports.report_api_key' => 'key']);

		static::assertSame([], $this->valuesOnDevice(['display.brightness' => '80%']));
	}

	public function testTheRunningFirmwareIsBesideTheUpdate(): void
	{
		$this->setPlayer(3, self::SUPERVISED);
		$this->actingAs(1);

		static::assertStringContainsString(': garlic-android/v2.0.0-devLphilips-FB01.09</p>', $this->html($this->show(3)));
	}

	private function html(ResponseInterface $response): string
	{
		$page = $this->page($response);

		return $this->container->get(AdapterInterface::class)->render($page->getTemplate(), $page->getTemplateData());
	}

	/**
	 * @return array<string,mixed>
	 */
	private function storedConfiguration(): array
	{
		return Serialization::unserializeSecure((string) $this->playerField(3, 'properties'));
	}

	public function testOnlyAPlayerWhichKnowsTheTaskListHasCommandsAndConfiguration(): void
	{
		$this->actingAs(1);
		static::assertSame(['general', 'connectivity', 'index'], array_column($this->page($this->show(3))->getTemplateData()['tabs'], 'MODULE'));
		$this->assertRedirect($this->storeCommands(['player_id' => '3', 'command' => 'reboot']), '/player');
		$this->assertRedirect($this->storeConfiguration(['player_id' => '3'] + self::CONFIGURATION), '/player');
		static::assertSame('', $this->playerField(3, 'commands'));

		$this->setPlayer(3, self::SUPERVISED);
		static::assertSame(['general', 'commands', 'configuration', 'reports', 'connectivity', 'index'], array_column($this->page($this->show(3))->getTemplateData()['tabs'], 'MODULE'));
	}

	public function testACommandIsGivenOnceAndCancelled(): void
	{
		$this->setPlayer(3, self::SUPERVISED . ", commands = 'update_configuration'");
		$this->actingAs(1);

		$this->assertRedirect($this->storeCommands(['player_id' => '3', 'command' => 'reboot']), '/player/device-management/3#commands');
		static::assertSame([$this->text('commands_saved')], $this->flash('success'));
		$this->storeCommands(['player_id' => '3', 'command' => 'reboot']);
		$this->storeCommands(['player_id' => '3', 'command' => 'clear_cache']);
		static::assertSame('update_configuration,reboot,clear_cache', $this->playerField(3, 'commands'));
		$html = $this->html($this->show(3));
		static::assertStringContainsString('name="command" value="reboot" disabled', $html);
		static::assertStringContainsString($this->text('command_waiting'), $html);
		static::assertStringNotContainsString('name="cancel" value="clear_webcache"', $html);

		$_SESSION['slimFlash'] = [];
		$this->assertRedirect($this->storeCommands(['player_id' => '3', 'cancel' => 'reboot']), '/player/device-management/3#commands');
		static::assertSame('update_configuration,clear_cache', $this->playerField(3, 'commands'));
		static::assertSame([$this->text('command_cancelled')], $this->flash('success'));
	}

	public function testAFetchedCommandCanNotBeCancelledTheConfigurationNeither(): void
	{
		$this->setPlayer(3, self::SUPERVISED . ", commands = 'update_configuration'");
		$this->actingAs(1);

		foreach (['reboot', 'update_configuration'] as $command)
		{
			$_SESSION['slimFlash'] = [];
			$this->assertRedirect($this->storeCommands(['player_id' => '3', 'cancel' => $command]), '/player/device-management/3#commands');
			static::assertSame([$this->text('command_fetched')], $this->flash('error'));
		}
		static::assertSame('update_configuration', $this->playerField(3, 'commands'));
	}

	/**
	 * @return array<string,array{mixed}>
	 */
	public static function unknownCommands(): array
	{
		return ['nothing' => [null], 'unknown' => ['rm -rf'], 'a list' => [['reboot']], 'not for an admin' => ['update_configuration'], 'firmware without a file' => ['update_firmware']];
	}

	#[DataProvider('unknownCommands')]
	public function testAnUnknownCommandIsRefused(mixed $command): void
	{
		$this->setPlayer(3, self::SUPERVISED);
		$this->actingAs(1);

		$this->page($this->storeCommands(['player_id' => '3', 'command' => $command]));

		static::assertSame([$this->text('invalid_selection')], $this->container->get(\Slim\Flash\Messages::class)->getMessages()['error'] ?? []);
		static::assertSame('', $this->playerField(3, 'commands'));
	}

	private function storeGeneral(string $name, string $refresh): ResponseInterface
	{
		return $this->controller->storeGeneral($this->request('POST', '/player/device-management/general', ['player_id' => '3', 'player_name' => $name, 'refresh' => $refresh]), $this->newResponse());
	}

	public function testNameAndRefreshAreForEveryPlayerAlsoWithoutASupervisor(): void
	{
		$this->setPlayer(3, "model = 6, firmware = 'garlic-macOS/v2.0.0-dev.1052'");
		$this->actingAs(1);

		$this->assertRedirect($this->storeGeneral(' Kasse & Eingang ', '600'), '/player/device-management/3#general');

		static::assertSame(['Kasse & Eingang', 600, ''], [$this->playerField(3, 'player_name'), (int) $this->playerField(3, 'refresh'), (string) $this->playerField(3, 'commands')]);
		static::assertSame([$this->text('general_saved')], $this->flash('success'));
		$html = $this->html($this->show(3));
		static::assertStringContainsString('name="player_name" value="Kasse &amp; Eingang"', $html);
		static::assertStringContainsString('name="refresh" value="600" min="60" max="86400"', $html);
	}

	public function testOnlyANewNameIsAConfigurationForThePlayer(): void
	{
		$this->setPlayer(3, self::SUPERVISED . ", player_name = 'Kasse', commands = 'reboot'");
		$this->actingAs(1);

		$this->storeGeneral('Kasse', '600');
		static::assertSame('reboot', $this->playerField(3, 'commands'));

		$this->storeGeneral('Eingang', '600');
		static::assertSame('reboot,update_configuration', $this->playerField(3, 'commands'));
	}

	/**
	 * @return array<string,array{string,string,string}>
	 */
	public static function wrongGeneral(): array
	{
		return [
			'no name'                     => [' ', '300', 'invalid_player_name'],
			'a name which ends the agent' => ['Kasse (links) unten', '300', 'invalid_player_name'],
			'no refresh'                  => ['Kasse', '', 'invalid_refresh'],
			'too often'                   => ['Kasse', '59', 'invalid_refresh'],
			'too seldom'                  => ['Kasse', '86401', 'invalid_refresh'],
			'no number'                   => ['Kasse', '5 min', 'invalid_refresh'],
		];
	}

	#[DataProvider('wrongGeneral')]
	public function testAWrongNameOrRefreshIsShownAgainAndNotStored(string $name, string $refresh, string $message): void
	{
		$this->actingAs(1);
		$before = $this->connection->fetchAssociative('SELECT * FROM player WHERE player_id = 3');

		$html = $this->html($this->storeGeneral($name, $refresh));

		static::assertSame([$this->text($message)], $this->container->get(\Slim\Flash\Messages::class)->getMessages()['error'] ?? []);
		static::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM player WHERE player_id = 3'));
		static::assertStringContainsString('name="player_name" value="' . trim($name) . '"', $html);
		static::assertStringContainsString('name="refresh" value="' . $refresh . '"', $html);
	}

	public function testTheConfigurationIsStoredPendingAndShownAgain(): void
	{
		$this->setPlayer(3, self::SUPERVISED . ", commands = 'reboot', properties = ?", serialize(['width' => 1920]));
		$this->actingAs(1);

		$this->assertRedirect($this->storeConfiguration(['player_id' => '3'] + self::CONFIGURATION), '/player/device-management/3#configuration');
		$this->storeConfiguration(['player_id' => '3'] + self::CONFIGURATION);

		static::assertSame('reboot,update_configuration', $this->playerField(3, 'commands'));
		static::assertSame(['width' => 1920] + self::CONFIGURATION, $this->storedConfiguration());

		$html = $this->html($this->show(3));
		static::assertStringContainsString($this->text('configuration_pending'), $html);
		static::assertStringContainsString($this->text('device_management_no_playlist'), $html);
		static::assertStringContainsString('name="volume" value="0"', $html);
		static::assertStringContainsString('value="90" selected', $html);
		static::assertStringContainsString('value="deep" selected', $html);
		static::assertStringContainsString('value="sunday" checked', $html);
		static::assertStringNotContainsString('value="tuesday" checked', $html);
		static::assertStringNotContainsString('{{', $html);
	}

	/**
	 * @return array<string,array{array<string,mixed>,string}>
	 */
	public static function wrongConfigurations(): array
	{
		return [
			'a file as content'             => [['content_url' => 'file:///etc/passwd'], 'invalid_content_url'],
			'content without a host'        => [['content_url' => 'https:///x'], 'invalid_content_url'],
			'content with a space'          => [['content_url' => 'https://hub.example.com/a b'], 'invalid_content_url'],
			'too loud'                      => [['volume' => '101'], 'invalid_percent'],
			'negative'                      => [['brightness' => '-1'], 'invalid_percent'],
			'a rotation which is none'      => [['rotation' => '45'], 'invalid_selection'],
			'an unknown standby'            => [['standby_mode' => 'off'], 'invalid_selection'],
			'an unknown day'                => [['reboot_days' => ['montag']], 'invalid_selection'],
			'a day without a time'          => [['reboot_time' => ''], 'invalid_reboot_time'],
			'a time which is none'          => [['reboot_time' => '24:00'], 'invalid_reboot_time'],
		];
	}

	/**
	 * @param array<string,mixed> $wrong
	 */
	#[DataProvider('wrongConfigurations')]
	public function testAWrongConfigurationIsShownAgainAndNotStored(array $wrong, string $message): void
	{
		$this->setPlayer(3, self::SUPERVISED);
		$this->actingAs(1);
		$before = $this->connection->fetchAssociative('SELECT * FROM player WHERE player_id = 3');

		$html = $this->html($this->storeConfiguration($wrong + ['player_id' => '3'] + self::CONFIGURATION));

		static::assertSame([$this->text($message)], $this->container->get(\Slim\Flash\Messages::class)->getMessages()['error'] ?? []);
		static::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM player WHERE player_id = 3'));
		static::assertStringContainsString('data-content-url=""', $html); // the question compares with the stored one
	}

	public function testEverythingMayBeEmpty(): void
	{
		$this->setPlayer(3, self::SUPERVISED);
		$this->actingAs(1);

		$this->assertRedirect($this->storeConfiguration(['player_id' => '3']), '/player/device-management/3#configuration');

		static::assertSame('', $this->storedConfiguration()['volume']);
		static::assertSame([], $this->storedConfiguration()['reboot_days']);
	}

	/**
	 * The controller with a mediapool which has one file: "fw", an IAdea firmware.
	 */
	private function withFirmware(): void
	{
		$container = $this->container;
		static::assertInstanceOf(Container::class, $container);
		$container->set(FirmwareProvider::class, new class implements FirmwareProvider
		{
			public function findFirmware(string $mediaId): ?array
			{
				return $mediaId === 'fw' ? ['media_id' => 'fw', 'filename' => 'xmp & co.pkg', 'checksum' => 'abc', 'extension' => 'pkg', 'size' => 7, 'md5' => 'def'] : null;
			}
		});
		$this->controller = $container->make(ShowDeviceManagementController::class, [
			'orchestrator' => $container->make(Orchestrator::class, ['playerDeviceManagementService' => $container->make(PlayerDeviceManagementService::class)])
		]);
	}

	public function testAnIadeaGetsAFirmware(): void
	{
		$this->withFirmware();
		$this->setPlayer(3, 'model = 5');
		$this->actingAs(1);

		$this->assertRedirect($this->storeCommands(['player_id' => '3', 'command' => 'update_firmware', 'firmware' => 'fw']), '/player/device-management/3#commands');
		static::assertSame('update_firmware', $this->playerField(3, 'commands'));
		static::assertSame('abc', $this->storedConfiguration()['firmware']['checksum']);
		$html = $this->html($this->show(3));
		static::assertStringContainsString('name="firmware" value="fw"', $html);
		static::assertStringContainsString('name="cancel" value="update_firmware"', $html);
		static::assertStringNotContainsString('choose-firmware', $html);
		static::assertStringContainsString('<output>xmp &amp; co.pkg</output>', $html);
		static::assertStringContainsString('id="mediaSelectorDialog"', $html);
	}

	/**
	 * The file stays, so it can be given again after a failed download.
	 */
	public function testTheFirmwareFileStaysWithoutTheCommand(): void
	{
		$this->withFirmware();
		$this->setPlayer(3, 'model = 5');
		$this->actingAs(1);
		static::assertStringContainsString('class="update-firmware" disabled', $this->html($this->show(3)));

		$this->storeCommands(['player_id' => '3', 'command' => 'update_firmware', 'firmware' => 'fw']);
		$this->storeCommands(['player_id' => '3', 'cancel' => 'update_firmware']);

		static::assertSame('', $this->playerField(3, 'commands'));
		$html = $this->html($this->show(3));
		static::assertStringContainsString('name="firmware" value="fw"', $html);
		static::assertStringNotContainsString('class="update-firmware" disabled', $html);
	}

	public function testTheFirmwareStaysPendingWithTheOtherCommandsAndTheConfiguration(): void
	{
		$this->withFirmware();
		$this->setPlayer(3, self::SUPERVISED);
		$this->actingAs(1);

		$this->storeCommands(['player_id' => '3', 'command' => 'reboot']);
		$this->storeCommands(['player_id' => '3', 'command' => 'update_firmware', 'firmware' => 'fw']);
		$this->assertRedirect($this->storeConfiguration(['player_id' => '3'] + self::CONFIGURATION), '/player/device-management/3#configuration');

		static::assertSame('reboot,update_firmware,update_configuration', $this->playerField(3, 'commands'));
		static::assertSame('abc', $this->storedConfiguration()['firmware']['checksum']);
		static::assertSame('80', $this->storedConfiguration()['brightness']);
	}

	public function testAnUnknownFirmwareIsRefused(): void
	{
		$this->withFirmware();
		$this->setPlayer(3, self::SUPERVISED);
		$this->actingAs(1);

		$html = $this->html($this->storeCommands(['player_id' => '3', 'command' => 'update_firmware', 'firmware' => 'other']));

		static::assertStringContainsString('name="firmware"', $html);
		static::assertSame([$this->text('invalid_selection')], $this->container->get(\Slim\Flash\Messages::class)->getMessages()['error'] ?? []);
		static::assertSame('', $this->playerField(3, 'commands'));
	}

	/**
	 * Another admin chose it from a directory which this one may not read.
	 */
	public function testAStoredFirmwareWhichTheUserCanNotReadIsKept(): void
	{
		$this->withFirmware();
		$this->setPlayer(3, self::SUPERVISED . ", commands = 'update_firmware', properties = ?", serialize(['firmware' => ['media_id' => 'foreign', 'filename' => 'foreign.apk', 'checksum' => 'x', 'extension' => 'apk', 'size' => 1, 'md5' => 'y']]));
		$this->actingAs(1);

		$html = $this->html($this->show(3));
		static::assertStringContainsString('name="firmware" value="foreign"', $html);
		static::assertStringContainsString('<output>foreign.apk</output>', $html);
		$this->storeCommands(['player_id' => '3', 'command' => 'update_firmware', 'firmware' => 'foreign']);

		static::assertSame('update_firmware', $this->playerField(3, 'commands'));
	}

	/**
	 * @return array<string,array{string,bool}>
	 */
	public static function firmwares(): array
	{
		return [
			'philips'          => ['garlic-android/v2.0.0-devLphilips-FB01.09', true],
			'garlic-launcher'  => ['garlic-android/v2.0.0.997Lgarlic-1.2.0', true],
			'an old launcher'  => ['garlic-android/v0.4.0.546Lv0.1.0.118.118', true],
			'a new supervisor' => ['garlic-linux/v2.0.0Lother-1.0', true],
			'none'             => ['garlic-macOS/v2.0.0-dev.1052', false],
			'only the letter'  => ['garlic-linux/v2.0.0L', false],
			'unknown'          => ['', false],
		];
	}

	/**
	 * Without a supervisor nobody restarts the device: garlic-player has no commands and no configuration then.
	 */
	#[DataProvider('firmwares')]
	public function testGarlicPlayerNeedsASupervisor(string $firmware, bool $isSupervised): void
	{
		$this->setPlayer(3, 'model = 6, firmware = ?', $firmware);
		$this->actingAs(1);

		$tabs = array_column($this->page($this->show(3))->getTemplateData()['tabs'], 'MODULE');
		static::assertSame($isSupervised ? ['general', 'commands', 'configuration', 'reports', 'connectivity', 'index'] : ['general', 'reports', 'connectivity', 'index'], $tabs);

		$this->storeCommands(['player_id' => '3', 'command' => 'reboot']);
		static::assertSame($isSupervised ? 'reboot' : '', (string) $this->playerField(3, 'commands'));
	}

	/**
	 * @return array<string,array{int,list<string>,list<string>}> model, commands and the fields which not every model has
	 */
	public static function models(): array
	{
		return [
			'unknown'       => [0, [], []],
			'IAdea XMP1x0'  => [1, ['update_firmware'], []],
			'IAdea XMP3x0'  => [2, ['reboot', 'update_firmware'], ['volume']],
			'IAdea XMP3x50' => [3, ['reboot', 'update_firmware'], ['volume']],
			'IAdea android' => [5, ['reboot', 'update_firmware'], ['volume', 'rotation']],
			'IDS'           => [7, ['update_firmware'], []],
		];
	}

	/**
	 * @param list<string> $commands
	 * @param list<string> $fields
	 */
	#[DataProvider('models')]
	public function testEveryModelHasItsOwnCommandsAndFields(int $model, array $commands, array $fields): void
	{
		$this->setPlayer(3, 'model = ?', $model);
		$this->actingAs(1);
		$html = $this->html($this->show(3));

		preg_match_all('/name="command" value="(\w+)"/', $html, $found);
		static::assertSame($commands, $found[1]);
		static::assertSame($fields, array_values(array_filter(['volume', 'rotation', 'standby_mode'], static fn(string $field): bool => str_contains($html, 'name="' . $field . '"'))));

		foreach (['reboot', 'clear_cache', 'clear_webcache'] as $command)
			$this->storeCommands(['player_id' => '3', 'command' => $command]);
		static::assertSame(in_array('reboot', $commands, true) ? 'reboot' : '', (string) $this->playerField(3, 'commands'));
		$this->storeConfiguration(['player_id' => '3'] + self::CONFIGURATION);
		static::assertSame($fields !== [], str_contains((string) $this->playerField(3, 'commands'), 'update_configuration'));
	}

	private function storeReports(mixed $reports): ResponseInterface
	{
		return $this->controller->storeReports($this->request('POST', '/player/device-management/reports', ['player_id' => '3', 'reports' => $reports]), $this->newResponse());
	}

	/**
	 * @return array<string,array{int,string}> model, the reports which are stored when all are checked
	 */
	public static function reports(): array
	{
		return [
			'IAdea XMP3x0'  => [2, 'inventory,played,events,configuration'],
			'IAdea android' => [5, 'inventory,played,events,configuration,executions'],
			'garlic'        => [6, 'inventory,played,events,configuration,executions'],
		];
	}

	#[DataProvider('reports')]
	public function testTheReportsOfTheModelAreSwitchedOnAndOff(int $model, string $stored): void
	{
		$this->setPlayer(3, 'model = ?', $model);
		$this->actingAs(1);

		$this->assertRedirect($this->storeReports(['executions', 'configuration', 'events', 'played', 'inventory', 'screenshot', ['x']]), '/player/device-management/3#reports');
		static::assertSame($stored, $this->playerField(3, 'reports'));
		preg_match_all('/name="reports\[\]" value="(\w+)" checked/', $this->html($this->show(3)), $found);
		static::assertSame($stored, implode(',', $found[1]));

		$this->storeReports(null);
		static::assertSame('', $this->playerField(3, 'reports'));
	}

	public function testWithoutReportsInTheSettingsNoPlayerHasTheTab(): void
	{
		$this->container->get(SettingsService::class)->save(1, 'player', []);
		$this->setPlayer(3, self::SUPERVISED . ", reports = 'played'");
		$this->actingAs(1);

		static::assertSame(['general', 'commands', 'configuration', 'connectivity', 'index'], array_column($this->page($this->show(3))->getTemplateData()['tabs'], 'MODULE'));
		$this->assertRedirect($this->storeReports(['inventory']), '/player');
		static::assertSame('played', $this->playerField(3, 'reports'), 'The choice is kept until the reports are on again.');
	}

	public function testReportsNeedAKnownModelAndAnAdmin(): void
	{
		$this->setPlayer(3, 'model = 0');
		$this->actingAs(1);
		$this->assertRedirect($this->storeReports(['inventory']), '/player');

		$this->setPlayer(3, 'model = 6');
		$this->connection->executeStatement('UPDATE player SET UID = 1 WHERE player_id = 3');
		$this->actingAs(2);
		$this->assertRedirect($this->storeReports(['inventory']), '/player');
		static::assertSame('', (string) $this->playerField(3, 'reports'));
	}
}
