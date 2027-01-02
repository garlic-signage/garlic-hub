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

namespace Tests\Integration\Modules\Player\Index;

use App\Shared\Transitions\Transition;
use App\Shared\Transitions\TransitionList;
use App\Shared\Transitions\TransitionStore;
use App\Framework\Config\Config;
use App\Modules\Player\Enums\PlayerModel;
use App\Modules\Player\Enums\PlayerStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * What a player gets on its request for the index, by its status. The answer is the path of the file.
 */
#[Group('acl')]
#[Group('io')]
class PlayerIndexServiceTest extends PlayerIndexTestCase
{
	public function testAnAgentWhichIsNoPlayerGetsTheForbiddenFileAndIsNotRegistered(): void
	{
		$path = $this->service()->handleIndexRequest(2, 'Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0', [], false);

		static::assertSame('/public/smil/defaults/forbidden.smil', $this->relative($path));
		static::assertFileExists($path);
		static::assertSame(0, $this->countPlayers());
	}

	public function testANewPlayerIsRegisteredForItsOwnerAndGetsTheUnreleasedFile(): void
	{
		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertSame('/public/smil/defaults/unreleased.smil', $this->relative($path));
		$row = $this->playerRow();
		static::assertSame(2, (int) $row['UID']);
		static::assertSame('Eingang', $row['player_name']);
		static::assertSame(PlayerModel::GARLIC->value, (int) $row['model']);
		static::assertSame('garlic-macOS/v0.6.0.679', $row['firmware']);
		static::assertSame(0, (int) $row['playlist_id']);
		static::assertSame(300, (int) $row['refresh']);
	}

	/**
	 * @return array<string,array{string,int,int}> the edition, the status and the licence of the new player
	 */
	public static function editions(): array
	{
		return [
			'edge: free of charge, released at once' => [Config::PLATFORM_EDITION_CORE, PlayerStatus::RELEASED->value, 1],
			'enterprise: the admin releases it'      => [Config::PLATFORM_EDITION_ENTERPRISE, PlayerStatus::UNRELEASED->value, 0],
		];
	}

	#[DataProvider('editions')]
	public function testTheEditionDecidesAboutTheStatusOfANewPlayer(string $edition, int $status, int $licence): void
	{
		$this->service($edition)->handleIndexRequest(2, self::AGENT, [], false);

		static::assertSame($status, (int) $this->playerRow()['status']);
		static::assertSame($licence, (int) $this->playerRow()['licence_id']);
	}

	public function testTheSecondRequestOfANewPlayerDoesNotRegisterItAgain(): void
	{
		$this->service()->handleIndexRequest(2, self::AGENT, [], false);
		$this->service()->handleIndexRequest(2, self::AGENT, [], false);
		$this->service()->handleIndexRequest(3, self::AGENT, [], false);

		static::assertSame(1, $this->countPlayers());
		static::assertSame(2, (int) $this->playerRow()['UID'], 'The owner is the one of the first request.');
	}

	public function testAPlayerWhichIsNotReleasedGetsTheUnreleasedFile(): void
	{
		$this->givePlayer(PlayerStatus::UNRELEASED->value);

		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertSame('/public/smil/defaults/unreleased.smil', $this->relative($path));
	}

	public function testAReleasedPlayerWithoutAPlaylistGetsTheReleasedFile(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value);

		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertSame('/public/smil/defaults/released.smil', $this->relative($path));
	}

	public function testTheLastAccessOfAKnownPlayerIsUpdated(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value);

		$this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertGreaterThan('2000-01-01 00:00:00', $this->playerRow()['last_access']);
	}

	public function testALauncherWhichWasInstalledLaterIsStored(): void
	{
		$this->service()->handleIndexRequest(2, self::AGENT, [], false);

		$this->service()->handleIndexRequest(2, str_replace('v0.6.0.679', 'v0.6.0.679Lgarlic-1.2.0', self::AGENT), [], false);

		static::assertSame('garlic-macOS/v0.6.0.679Lgarlic-1.2.0', $this->playerRow()['firmware']);
	}

	public function testAReleasedPlayerGetsTheIndexOfItsPlaylistInItsOwnDirectory(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value, 1);

		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertSame('/var/smil/indexes/' . self::UUID . '/1.smil', $this->relative($path));
		$smil = (string) file_get_contents($path);
		static::assertStringContainsString('<smil', $smil);
		static::assertStringContainsString('Eingang - Annas Lobby', $smil);
		static::assertStringNotContainsString('{{', $smil);
	}

	public function testTheIndexHasTheRefreshIntervalOfThePlayer(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value, 1);
		foreach ([60, 900] as $refresh)
		{
			$this->connection->update('player', ['refresh' => $refresh], ['player_id' => 5]);

			$index = (string) file_get_contents($this->service()->handleIndexRequest(2, self::AGENT, [], false));

			static::assertStringContainsString('<meta http-equiv="Refresh" content="' . $refresh . '" />', $index);
		}
	}

	public function testTheScreenIsBlankOutsideOfTheScreenTimes(): void
	{
		foreach ([self::AGENT, 'ADAPI/1.0 (UUID:' . self::UUID . '; NAME:Eingang) SK8855-ADAPI/2.0.5 (MODEL:XMP-2200)'] as $agent)
		{
			$this->connection->executeStatement('DELETE FROM player');
			$this->givePlayer(PlayerStatus::RELEASED->value, 1);
			$this->connection->update('player', ['screen_times' => serialize([['day' => 0, 'periods' => [['start' => '08:00', 'end' => '00:00']]]])], ['player_id' => 5]);
			$this->service()->handleIndexRequest(2, $agent, [], false); // stores the model of the agent

			$index = (string) file_get_contents($this->service()->handleIndexRequest(2, $agent, [], false));

			static::assertMatchesRegularExpression('#<ref begin="wallclock\(R/[\d-]+\+w2T00:00:00/P1W\)" end="wallclock\(R/[\d-]+\+w1T08:00:00/P1W\)" dur="indefinite" src="adapi:blankScreen"/>#', $index, $agent);
		}
	}

	/**
	 * The media only name the transitions, so a change in the settings needs no export.
	 */
	public function testTheIndexDefinesTheTransitionsOfTheSettings(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value, 1);
		$this->writePlaylistItems('<img src="a.jpg" transIn="default" transOut="default-out" />');
		$index = (string) file_get_contents($this->service()->handleIndexRequest(2, self::AGENT, [], false));
		static::assertSame([], $this->transitions($index));
		static::assertStringContainsString('<body fillDefault="remove">', $index);

		$slow = Transition::create(3, ['name' => 'Slow', 'type' => 'fade', 'duration' => 3]);
		$wipe = Transition::create(4, ['name' => 'Up', 'type' => 'barWipe', 'variant' => 'bottomToTop', 'duration' => 0.8]);
		static::assertNotNull($slow);
		static::assertNotNull($wipe);
		new TransitionStore($this->directory . '/settings')->save(new TransitionList([$slow, $wipe], 3, 5));
		$index = (string) file_get_contents($this->service()->handleIndexRequest(2, self::AGENT, [], false));
		static::assertSame([
			'<transition xml:id="default" type="fade" dur="3s" />',
			'<transition xml:id="transition-3" type="fade" dur="3s" />',
			'<transition xml:id="transition-4" type="barWipe" subtype="topToBottom" direction="reverse" dur="0.8s" />'
		], $this->transitions($index));
		static::assertStringContainsString('<body fillDefault="transition">', $index);
	}

	/**
	 * @return list<string>
	 */
	private function transitions(string $index): array
	{
		preg_match_all('/<transition [^>]*>/', $index, $matches);

		return $matches[0];
	}

	public function testTheIndexIsNotWrittenAgainWhenNothingChanged(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value, 1);
		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], false);
		touch($path, 1_750_000_000);
		clearstatcache();

		$this->service()->handleIndexRequest(2, self::AGENT, [], false);
		clearstatcache();

		static::assertSame(1_750_000_000, filemtime($path));
	}

	public function testTheIndexIsWrittenAgainWhenThePlaylistChanged(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value, 1);
		$path   = $this->service()->handleIndexRequest(2, self::AGENT, [], false);
		$before = file_get_contents($path);

		$this->connection->executeStatement("UPDATE playlists SET playlist_name = 'Neuer Name' WHERE playlist_id = 1");
		$this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertNotSame($before, file_get_contents($path));
		static::assertStringContainsString('Eingang - Neuer Name', (string) file_get_contents($path));
	}

	/**
	 * @return array<string,array{int,string}> the status and the file which a player with this status gets
	 */
	public static function statusFiles(): array
	{
		return [
			'debug ftp'            => [PlayerStatus::DEBUG_FTP->value, '/public/smil/tests/index.smil'],
			'smil is ok'           => [PlayerStatus::TEST_SMIL_OK->value, '/public/smil/simulations/without_errors.smil'],
			'smil with an error'   => [PlayerStatus::TEST_SMIL_ERROR->value, '/public/smil/simulations/broken_index.smil'],
			'no content'           => [PlayerStatus::TEST_NO_CONTENT->value, '/public/smil/simulations/unreachable_content.smil'],
			'no prefetch content'  => [PlayerStatus::TEST_NO_PREFETCH->value, '/public/smil/simulations/unreachable_prefetch_content.smil'],
		];
	}

	#[DataProvider('statusFiles')]
	public function testAPlayerInATestStatusGetsItsTestFile(int $status, string $file): void
	{
		$this->givePlayer($status);

		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertSame($file, $this->relative($path));
		static::assertFileExists($path);
	}

	/**
	 * @return array<string,array{int}>
	 */
	public static function statusesWithoutAFile(): array
	{
		return ['not used 6' => [6], 'not used 7' => [7], 'unknown' => [99], 'negative' => [-1]];
	}

	/**
	 * A status the application does not know is no reason for an error page for the player: it gets nothing.
	 */
	#[DataProvider('statusesWithoutAFile')]
	public function testAStatusWithoutAFileGivesNoFileAndAnEntryInTheLog(int $status): void
	{
		$this->givePlayer($status);

		static::assertSame('', $this->service()->handleIndexRequest(2, self::AGENT, [], false));
		static::assertTrue($this->logs->hasErrorThatContains('Unknown player status'));
	}

	public function testTheLocalPlayerIsRegisteredWithTheIdOneAndTheLocalApi(): void
	{
		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], true);

		$row = $this->playerRow();
		static::assertSame(1, (int) $row['player_id']);
		static::assertSame(PlayerStatus::RELEASED->value, (int) $row['status']);
		static::assertSame('http://localhost:8080/v2', $row['api_endpoint']);
		static::assertSame(1, (int) $row['is_intranet']);
		static::assertSame(1, (int) $row['licence_id']);
		static::assertSame('/public/smil/defaults/released.smil', $this->relative($path));
	}

	public function testTheLocalPlayerInDockerUsesTheHostOfDocker(): void
	{
		$this->service(Config::PLATFORM_EDITION_CORE, Config::APP_CONTAINER_DOCKER)->handleIndexRequest(2, self::AGENT, [], true);

		static::assertSame('http://host.docker.internal:8080/v2', $this->playerRow()['api_endpoint']);
	}

	public function testTheLocalPlayerKeepsItsUuid(): void
	{
		$this->service()->handleIndexRequest(2, self::AGENT, [], true);

		$other = 'GAPI/1.0 (UUID:15920d5d-7e68-4a61-a145-15b58b6d2090; NAME:Other) garlic/v1 (MODEL:Garlic)';

		static::assertSame('', $this->service()->handleIndexRequest(2, $other, [], true));
		static::assertTrue($this->logs->hasErrorThatContains('Wrong Uuid for local player'));
		static::assertSame(1, $this->countPlayers());
		static::assertSame(self::UUID, $this->playerRow()['uuid']);
	}

	public function testTheRequestOfAKnownLocalPlayerUpdatesItsLastAccess(): void
	{
		$this->service()->handleIndexRequest(2, self::AGENT, [], true);
		$this->connection->executeStatement("UPDATE player SET last_access = '2000-01-01 00:00:00' WHERE player_id = 1");

		$this->service()->handleIndexRequest(2, self::AGENT, [], true);

		static::assertGreaterThan('2000-01-01 00:00:00', $this->playerRow()['last_access']);
	}

	/**
	 * The device as the database knows it after its registration: model and firmware of its agent.
	 */
	private function giveDevice(int $status, int $playlistId, PlayerModel $model, string $firmware): void
	{
		$this->givePlayer($status, $playlistId);
		$this->connection->executeStatement('UPDATE player SET model = ?, firmware = ? WHERE player_id = 5', [$model->value, $firmware]);
	}

	/**
	 * @return array<string,array{string,PlayerModel,string}> the agent of the device, its model and firmware
	 */
	public static function devices(): array
	{
		return [
			'garlic'       => [self::AGENT, PlayerModel::GARLIC, 'garlic-macOS/v0.6.0.679'],
			'an old garlic' => ['GAPI/1.0 (UUID:' . self::UUID . '; NAME:Eingang) garlic-linux/v0.5.0.400 (MODEL:Garlic)', PlayerModel::GARLIC, 'garlic-linux/v0.5.0.400'],
			'iadea android' => ['ADAPI/1.0 (UUID:' . self::UUID . '; NAME:Eingang) SK8855-ADAPI/2.0.5 (MODEL:XMP-2200)', PlayerModel::IADEA_XMP2X00, 'SK8855-ADAPI/2.0.5'],
			'iadea 330'    => ['ADAPI/1.0 (UUID:' . self::UUID . '; NAME:Eingang) SK8855-ADAPI/2.0.5 (MODEL:XMP-330)', PlayerModel::IADEA_XMP3X0, 'SK8855-ADAPI/2.0.5'],
		];
	}

	/**
	 * The preview gets the index of the device, whatever the device is: the file of the device stays untouched.
	 */
	#[DataProvider('devices')]
	public function testThePreviewGetsTheIndexOfTheDevice(string $agent, PlayerModel $model, string $firmware): void
	{
		$this->giveDevice(PlayerStatus::RELEASED->value, 1, $model, $firmware);
		$devicePath = $this->service()->handleIndexRequest(2, $agent, [], false);
		$device     = (string) file_get_contents($devicePath);
		touch($devicePath, 1_750_000_000);
		clearstatcache();

		$previewPath = $this->service()->handlePreviewRequest(5);
		clearstatcache();

		static::assertSame($devicePath, $previewPath);
		static::assertSame($device, (string) file_get_contents($previewPath));
		static::assertSame(1_750_000_000, filemtime($previewPath));
	}

	private function fetched(): string
	{
		return (string) @file_get_contents($this->directory . '/var/smil/indexes/' . self::UUID . '/fetched.smil');
	}

	public function testTheFetchedIndexIsKeptAndThePreviewDoesNotChangeIt(): void
	{
		$this->giveDevice(PlayerStatus::RELEASED->value, 1, PlayerModel::GARLIC, 'garlic-macOS/v0.6.0.679');
		$path    = $this->service()->handleIndexRequest(2, self::AGENT, ['REQUEST_METHOD' => 'GET'], false);
		$fetched = (string) file_get_contents($path);
		static::assertSame($fetched, $this->fetched());

		$this->connection->executeStatement("UPDATE player SET commands = 'reboot' WHERE uuid = ?", [self::UUID]);
		$this->service()->handlePreviewRequest(5);
		static::assertStringContainsString('task_scheduler.xml', (string) file_get_contents($path));
		static::assertSame($fetched, $this->fetched());

		$this->service()->handleIndexRequest(2, self::AGENT, ['REQUEST_METHOD' => 'HEAD'], false);
		static::assertSame($fetched, $this->fetched());

		$this->service()->handleIndexRequest(2, self::AGENT, ['REQUEST_METHOD' => 'GET'], false);
		static::assertStringContainsString('task_scheduler.xml', $this->fetched());
	}

	public function testTheFetchedIndexOfAPlayerInATestStatusIsItsTestFile(): void
	{
		$this->givePlayer(PlayerStatus::TEST_SMIL_OK->value);

		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertNotSame('', $this->fetched());
		static::assertSame((string) file_get_contents($path), $this->fetched());
	}

	public function testThePreviewLeavesNoLastAccess(): void
	{
		$this->giveDevice(PlayerStatus::RELEASED->value, 1, PlayerModel::GARLIC, 'garlic-macOS/v0.6.0.679');

		$path = $this->service()->handlePreviewRequest(5);

		static::assertSame('/var/smil/indexes/' . self::UUID . '/1.smil', $this->relative($path));
		static::assertSame('2000-01-01 00:00:00', $this->playerRow()['last_access']);
	}

	public function testThePreviewOfAPlayerInATestStatusGetsItsTestFile(): void
	{
		$this->givePlayer(PlayerStatus::TEST_SMIL_OK->value);

		$path = $this->service()->handlePreviewRequest(5);

		static::assertSame('/public/smil/simulations/without_errors.smil', $this->relative($path));
		static::assertSame('2000-01-01 00:00:00', $this->playerRow()['last_access']);
	}

	public function testThePreviewOfAnUnknownPlayerGivesNothingAndRegistersNothing(): void
	{
		static::assertSame('', $this->service()->handlePreviewRequest(5));
		static::assertSame(0, $this->countPlayers());
	}

	public function testThePreviewOfAPlayerWithAnUnknownStatusGivesNothingAndAnEntryInTheLog(): void
	{
		$this->givePlayer(99);

		static::assertSame('', $this->service()->handlePreviewRequest(5));
		static::assertTrue($this->logs->hasErrorThatContains('Error fetch preview index'));
	}

	/**
	 * The layout of the editor is in the database, the one of the players in the file of the export.
	 */
	public function testAMultizonePlaylistIsPlayedWithTheLayoutOfItsExport(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value, 3);
		$this->connection->executeStatement("UPDATE playlists SET playlist_mode = 'multizone', layout = ? WHERE playlist_id = 3", [serialize($this->layout('1280x720', 111))]);
		mkdir($this->directory . '/var/smil/playlists/3', 0775, true);
		file_put_contents($this->directory . '/var/smil/playlists/3/layout.json', json_encode($this->layout('1920x1080', 777)));

		foreach ([$this->service()->handleIndexRequest(2, self::AGENT, [], false), $this->service()->handlePreviewRequest(5)] as $path)
		{
			$index = (string) file_get_contents($path);
			static::assertStringContainsString('777', $index);
			static::assertStringContainsString('1920', $index);
			static::assertStringNotContainsString('111', $index);
			static::assertStringNotContainsString('1280', $index);
		}
	}

	public function testAMultizonePlaylistWhichWasNeverExportedShowsNoZones(): void
	{
		$this->givePlayer(PlayerStatus::RELEASED->value, 3);
		$this->connection->executeStatement("UPDATE playlists SET playlist_mode = 'multizone', layout = ? WHERE playlist_id = 3", [serialize($this->layout('1280x720', 111))]);

		$path = $this->service()->handleIndexRequest(2, self::AGENT, [], false);

		static::assertFileExists($path);
		static::assertStringNotContainsString('111', (string) file_get_contents($path));
		static::assertFalse($this->logs->hasErrorRecords());
	}

	/**
	 * @return array<string,mixed>
	 */
	private function layout(string $resolution, int $left): array
	{
		return ['resolution' => $resolution, 'zoom' => 50, 'export_unit' => 'pixel', 'zones' => [
			['zone_name' => 'Main', 'zone_left' => $left, 'zone_top' => 0, 'zone_width' => 640, 'zone_height' => 480, 'zone_z-index' => 0, 'zone_bgcolor' => '#ff0000', 'zone_playlist_id' => 0]
		]];
	}
}
