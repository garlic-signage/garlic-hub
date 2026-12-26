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

namespace Tests\Integration\Modules\Player\Index;

use App\Modules\Player\Enums\PlayerCommands;
use App\Modules\Player\Controller\PlayerTasksController;
use App\Modules\Player\Enums\PlayerModel;
use App\Modules\Player\Enums\PlayerStatus;
use App\Modules\Player\Repositories\PlayerIndexRepository;
use App\Shared\Settings\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;
use SimpleXMLElement;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

/**
 * The way of a command to the player: its index names the task list, the list names the configuration. What the
 * player has fetched is not offered again.
 */
#[Group('acl')]
#[Group('io')]
class PlayerTasksTest extends PlayerIndexTestCase
{
	private function give(string $commands, mixed $properties = null, string $name = 'Eingang'): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value, 1);
		$this->connection->executeStatement('UPDATE player SET model = 6, commands = ?, properties = ?, player_name = ? WHERE uuid = ?', [$commands, serialize($properties ?? []), $name, self::UUID]);
	}

	private function fetchTasks(string $method = 'GET', string $uuid = self::UUID): ResponseInterface
	{
		$request = new ServerRequestFactory()->createServerRequest($method, '/smil-index/x/task_scheduler.xml', ['HTTP_HOST' => 'hub.example.com:8080']);

		return $this->container->get(PlayerTasksController::class)->taskSchedule($request, new Response(), ['uuid' => $uuid]);
	}

	private function fetchConfiguration(string $checksum, string $method = 'GET'): ResponseInterface
	{
		$request = new ServerRequestFactory()->createServerRequest($method, '/smil-index/x/configuration-x.xml');

		return $this->container->get(PlayerTasksController::class)->configuration($request, new Response(), ['uuid' => self::UUID, 'checksum' => $checksum]);
	}

	/**
	 * The tasks in their order, as the player reads them.
	 *
	 * @return list<SimpleXMLElement>
	 */
	private function tasks(ResponseInterface $response): array
	{
		static::assertSame(200, $response->getStatusCode());
		$xml = simplexml_load_string((string) $response->getBody());
		static::assertInstanceOf(SimpleXMLElement::class, $xml);

		return iterator_to_array($xml->timedTaskList->children(), false);
	}

	/**
	 * @return array<string,string>
	 */
	private function props(ResponseInterface $response): array
	{
		static::assertSame(200, $response->getStatusCode());
		$xml = simplexml_load_string((string) $response->getBody());
		static::assertInstanceOf(SimpleXMLElement::class, $xml);
		$props = [];
		foreach ($xml->userPref->prop as $prop)
			$props[(string) $prop['name']] = (string) $prop['value'];

		return $props;
	}

	public function testTheIndexNamesTheTaskListOnlyWhileACommandIsPending(): void
	{
		$this->give('reboot');
		$server = ['HTTP_HOST' => 'hub.example.com:8080'];

		$path = $this->service()->handleIndexRequest(2, self::AGENT, $server, false);
		static::assertStringContainsString('<action>http://hub.example.com:8080/smil-index/' . self::UUID . '/task_scheduler.xml</action>', (string) file_get_contents($path));

		$this->fetchTasks();
		$path = $this->service()->handleIndexRequest(2, self::AGENT, $server, false);
		static::assertStringNotContainsString('TaskSchedule', (string) file_get_contents($path));
	}

	/**
	 * @return array<string,array{array<string,string>,list<string>,2?:string}> the settings, the addresses in the index, the switch of the scheduler
	 */
	public static function reportServers(): array
	{
		$external = ['Reports.enabled' => '1', 'Reports.server' => 'external', 'Reports.report_server_url' => 'https://reports.example.com/upload/', 'Reports.report_api_url' => ''];

		return [
			'default'  => [[], []],
			'internal' => [['Reports.enabled' => '1', 'Reports.server' => 'internal'], ['http://hub.example.com:8080/device-logs/inventory-' . self::UUID . '.xml', 'http://hub.example.com:8080/device-logs']],
			'internal without scheduler' => [['Reports.enabled' => '1', 'Reports.server' => 'internal'], [], '0'],
			'external' => [$external, ['http://hub.example.com:8080/device-logs/inventory-' . self::UUID . '.xml', 'https://reports.example.com/upload']],
			'external without scheduler' => [$external, ['https://reports.example.com/upload'], '0'],
			'off'      => [['Reports.enabled' => '0'] + $external, []]
		];
	}

	/**
	 * @param array<string,string> $settings
	 * @param list<string> $expected
	 */
	#[DataProvider('reportServers')]
	public function testTheIndexNamesTheReportsOnlyWhileTheyAreOn(array $settings, array $expected, string $scheduler = '1'): void
	{
		$this->container->get(SettingsService::class)->save(1, 'system', ['Scheduler.enabled' => $scheduler]);
		$this->container->get(SettingsService::class)->save(1, 'player', $settings);
		$this->give('');
		$this->connection->executeStatement("UPDATE player SET reports = 'inventory,played'");

		$path = $this->service()->handleIndexRequest(2, self::AGENT, ['HTTP_HOST' => 'hub.example.com:8080'], false);

		preg_match_all('#<action>(.*)</action>#', (string) file_get_contents($path), $found);
		static::assertSame($expected, $found[1]);
	}

	public function testARequestOfThePlayerIsNotedButNoPreview(): void
	{
		$this->container->get(SettingsService::class)->save(1, 'system', ['Scheduler.enabled' => '1']);
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '1', 'Reports.server' => 'internal']);
		$this->give('');

		$this->service()->handleIndexRequest(2, self::AGENT, [], false);
		$this->service()->handlePreviewRequest((int) $this->playerRow()['player_id']);

		$lines = array_merge(...array_map(static fn(string $file): array => file($file) ?: [], glob($this->directory . '/connects/*.jsonl') ?: []));
		static::assertCount(1, $lines);
		static::assertSame([self::UUID, 300], [json_decode($lines[0], true)['player_id'], json_decode($lines[0], true)['refresh']]);
	}

	public function testTheRestartIsTheLastTaskAndNothingIsOfferedTwice(): void
	{
		$this->give('reboot,clear_webcache,clear_cache');

		$tasks = $this->tasks($this->fetchTasks());

		static::assertSame(['applyCommand', 'applyCommand', 'shutdownPlayer'], array_map(static fn(SimpleXMLElement $task): string => $task->getName(), $tasks));
		static::assertSame(['clear_webcache', 'clear_playercache'], [(string) $tasks[0]->command, (string) $tasks[1]->command]);
		static::assertCount(3, array_unique(array_map(static fn(SimpleXMLElement $task): string => (string) $task['id'], $tasks)));
		static::assertSame([PlayerCommands::CLEAR_WEBCACHE, PlayerCommands::CLEAR_CACHE, PlayerCommands::REBOOT], array_map(static fn(SimpleXMLElement $task): ?PlayerCommands => PlayerCommands::ofTask((string) $task['id']), $tasks));
		static::assertSame('', $this->playerRow()['commands']);
		static::assertSame(404, $this->fetchTasks()->getStatusCode());
	}

	/**
	 * The player asks with HEAD first and compares the length.
	 */
	public function testHeadTakesNoCommandAndTellsTheLength(): void
	{
		$this->give('reboot,update_configuration');

		$head = $this->fetchTasks('HEAD');
		static::assertSame('', (string) $head->getBody());
		static::assertSame('reboot,update_configuration', $this->playerRow()['commands']);

		$get = $this->fetchTasks();
		static::assertSame($head->getHeaderLine('Content-Length'), (string) strlen((string) $get->getBody()));
	}

	public function testTheConfigurationStaysPendingUntilItsFileIsFetched(): void
	{
		$this->give('update_configuration', [
			'width' => 1920, 'content_url' => 'https://hub.example.com/smil-index?a=1&b=2', 'volume' => '0', 'brightness' => '80', 'rotation' => '90',
			'standby_mode' => 'deep', 'reboot_time' => '03:30', 'reboot_days' => ['monday', 'sunday']
		], 'Kasse & "Eingang"');

		[$task]   = $this->tasks($this->fetchTasks());
		$checksum = (string) $task->contentChecksum;
		static::assertSame('updateSettings', $task->getName());
		static::assertSame('http://hub.example.com:8080/smil-index/' . self::UUID . '/configuration-' . $checksum . '.xml', (string) $task->sourceURI);
		static::assertSame('update_configuration', $this->playerRow()['commands']);
		static::assertSame(200, $this->fetchConfiguration($checksum, 'HEAD')->getStatusCode());
		static::assertSame('update_configuration', $this->playerRow()['commands']);

		$response = $this->fetchConfiguration($checksum);

		static::assertSame($checksum, md5((string) $response->getBody()));
		static::assertSame((string) $task->contentLength, (string) strlen((string) $response->getBody()));
		static::assertSame([
			'info.playerName' => 'Kasse & "Eingang"', 'content.bootFromServer' => 'true', 'content.serverUrl' => 'https://hub.example.com/smil-index?a=1&b=2',
			'brightness' => '80%', 'volume' => '0%', 'hardware.videoOut.0.rotation' => '90', 'standby_mode' => 'deep',
			'schedule.reboot.days' => 'monday sunday', 'schedule.reboot.time' => '03:30'
		], $this->props($response));
		static::assertSame('', $this->playerRow()['commands']);
		static::assertSame(404, $this->fetchConfiguration($checksum)->getStatusCode());
	}

	public function testAConfigurationWithEmptyFieldsHasOnlyTheNameAndNoRestart(): void
	{
		$this->give('update_configuration', ['content_url' => '', 'volume' => '', 'reboot_time' => '', 'reboot_days' => []]);
		[$task] = $this->tasks($this->fetchTasks());

		static::assertSame(['info.playerName' => 'Eingang', 'schedule.reboot.days' => 'none', 'schedule.reboot.time' => ''], $this->props($this->fetchConfiguration((string) $task->contentChecksum)));
	}

	public function testANewNameAloneLeavesThePlanOfTheRestartToThePlayer(): void
	{
		$this->give('update_configuration', []);
		[$task] = $this->tasks($this->fetchTasks());

		static::assertSame(['info.playerName' => 'Eingang'], $this->props($this->fetchConfiguration((string) $task->contentChecksum)));
	}

	/**
	 * @return array<string,array{PlayerModel,array<string,string>}>
	 */
	public static function iadeaConfigurations(): array
	{
		$old = [
			'info.playerName' => 'Eingang', 'content.bootFromServer' => 'true', 'content.serverUrl' => 'https://hub.example.com/',
			'display.brightness' => '80%', 'audio.soundLevel' => '0%',
			'task.scheduledReboot.days' => 'Monday Sunday', 'task.scheduledReboot.time' => '03:30'
		];

		return [
			'XMP-3x0'  => [PlayerModel::IADEA_XMP3X0, $old],
			'XMP-3x50' => [PlayerModel::IADEA_XMP3X50, $old],
			'android'  => [PlayerModel::IADEA_XMP2X00, [
				'info.playerName' => 'Eingang', 'content.bootFromServer' => 'true', 'content.serverUrl' => 'https://hub.example.com/',
				'display.brightness' => '80%', 'hardware.audioOut.0.masterSoundLevel' => '0%', 'hardware.videoOut.0.rotation' => '90',
				'time.autoTime.enabled' => 'true', 'schedule.reboot.days' => 'Monday Sunday', 'schedule.reboot.time' => '03:30'
			]]
		];
	}

	/**
	 * Every IAdea gets the names it knows, and never a user with an empty password.
	 *
	 * @param array<string,string> $expected
	 */
	#[DataProvider('iadeaConfigurations')]
	public function testAnIadeaGetsItsOwnConfiguration(PlayerModel $model, array $expected): void
	{
		$this->give('update_configuration', [
			'content_url' => 'https://hub.example.com/', 'volume' => '0', 'brightness' => '80', 'rotation' => '90',
			'standby_mode' => 'deep', 'reboot_time' => '03:30', 'reboot_days' => ['monday', 'sunday']
		]);
		$this->connection->executeStatement('UPDATE player SET model = ? WHERE uuid = ?', [$model->value, self::UUID]);
		[$task] = $this->tasks($this->fetchTasks());

		$response = $this->fetchConfiguration((string) $task->contentChecksum);

		static::assertSame($expected, $this->props($response));
		static::assertStringNotContainsString('<security>', (string) $response->getBody());
	}

	public function testAnIadeaWithoutAWeekdayHasNoRestart(): void
	{
		$this->give('update_configuration', ['reboot_time' => '03:00', 'reboot_days' => []]);
		$this->connection->executeStatement('UPDATE player SET model = 2 WHERE uuid = ?', [self::UUID]);
		[$task] = $this->tasks($this->fetchTasks());

		static::assertSame('', $this->props($this->fetchConfiguration((string) $task->contentChecksum))['task.scheduledReboot.days']);
	}

	/**
	 * Saved again between the task list and the file: the player gets the new one with a new task.
	 */
	public function testAConfigurationWhichWasChangedMeanwhileIsNotLost(): void
	{
		$this->give('update_configuration', ['volume' => '10']);
		[$task] = $this->tasks($this->fetchTasks());
		$this->connection->executeStatement('UPDATE player SET properties = ? WHERE uuid = ?', [serialize(['volume' => '20']), self::UUID]);

		static::assertSame(404, $this->fetchConfiguration((string) $task->contentChecksum)->getStatusCode());
		static::assertSame('update_configuration', $this->playerRow()['commands']);
	}

	public function testACommandWhichWasAddedMeanwhileIsNotLost(): void
	{
		$this->give('reboot,clear_cache');
		$repository = new PlayerIndexRepository($this->connection);

		static::assertFalse($repository->replaceCommands(5, ['reboot'], []));
		static::assertSame('reboot,clear_cache', $this->playerRow()['commands']);
	}

	public function testAnUnknownPlayerAndAnUnknownCommandGiveNothing(): void
	{
		static::assertSame(404, $this->fetchTasks()->getStatusCode());

		$this->give('update_firmware');
		static::assertSame(404, $this->fetchTasks()->getStatusCode());
		static::assertSame('update_firmware', $this->playerRow()['commands']);
	}

	private const array FIRMWARE = ['media_id' => 'm', 'filename' => 'x.pkg', 'checksum' => 'abc123', 'extension' => 'pkg', 'size' => 4711, 'md5' => '0123456789abcdef0123456789abcdef'];

	public function testTheFirmwareNamesTheFileInTheMediapool(): void
	{
		$this->give('update_firmware', ['firmware' => self::FIRMWARE]);

		static::assertSame(200, $this->fetchTasks('HEAD')->getStatusCode());
		static::assertSame('update_firmware', $this->playerRow()['commands']);
		[$task] = $this->tasks($this->fetchTasks());

		static::assertSame('firmwareUpdate', $task->getName());
		static::assertNotSame('', (string) $task['id']);
		static::assertSame('http://hub.example.com:8080/delivery.php/abc123.pkg', (string) $task->sourceURI);
		static::assertSame('4711', (string) $task->contentLength);
		static::assertSame(self::FIRMWARE['md5'], (string) $task->contentChecksum);
		static::assertSame('MD5', (string) $task->checksumMethod);
		static::assertSame('', $this->playerRow()['commands']);
	}

	/**
	 * A restart would interrupt the download, so the firmware waits for the list after it.
	 */
	public function testTheFirmwareComesAfterTheOtherCommands(): void
	{
		$this->give('update_firmware,reboot,clear_cache', ['firmware' => self::FIRMWARE]);

		$names = static fn(array $tasks): array => array_map(static fn(SimpleXMLElement $task): string => $task->getName(), $tasks);
		static::assertSame(['applyCommand', 'shutdownPlayer'], $names($this->tasks($this->fetchTasks())));
		static::assertSame('update_firmware', $this->playerRow()['commands']);
		static::assertSame(['firmwareUpdate'], $names($this->tasks($this->fetchTasks())));
	}

	/**
	 * @return array<string,array{string,PlayerModel}>
	 */
	public static function iadeas(): array
	{
		return ['old' => ['XMP-330', PlayerModel::IADEA_XMP3X0], 'with html' => ['XMP-3250', PlayerModel::IADEA_XMP3X50], 'android' => ['XMP-2200', PlayerModel::IADEA_XMP2X00]];
	}

	#[DataProvider('iadeas')]
	public function testTheIndexOfAnIadeaNamesTheTaskList(string $name, PlayerModel $model): void
	{
		$this->give('update_firmware', ['firmware' => self::FIRMWARE]);
		$this->connection->executeStatement('UPDATE player SET model = ? WHERE uuid = ?', [$model->value, self::UUID]);

		$path = $this->service()->handleIndexRequest(2, 'ADAPI/1.0 (UUID:' . self::UUID . '; NAME:Eingang) SK8855-ADAPI/2.0.5 (MODEL:' . $name . ')', ['HTTP_HOST' => 'hub.example.com:8080'], false);
		$index = simplexml_load_string((string) file_get_contents($path));

		static::assertInstanceOf(SimpleXMLElement::class, $index);
		$subscription = $index->head->metadata->children('http://schemas.adfotain.org/adapi-1.0')->{'x-server'}->subscriptionList->subscription;
		static::assertSame('TaskSchedule', (string) $subscription->type);
		static::assertSame('http://hub.example.com:8080/smil-index/' . self::UUID . '/task_scheduler.xml', (string) $subscription->action);
	}
}
