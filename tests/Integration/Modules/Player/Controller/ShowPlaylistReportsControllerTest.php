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

namespace Tests\Integration\Modules\Player\Controller;

use App\Framework\TemplateEngine\AdapterInterface;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Controller\ShowPlaylistReportsController;
use App\Modules\Player\Reports\ReportIngestService;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;
use App\Shared\Settings\SettingsService;
use DateTimeImmutable;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;

/**
 * The page /playlists/reports/{id}: the plays of a playlist with the nested ones on all players, over the real DuckDB.
 */
#[Group('acl')]
class ShowPlaylistReportsControllerTest extends PlayerControllerTestCase
{
	private const string ANNA_1 = '11111111-1111-4111-8111-111111111111';
	private const string ANNA_2 = '22222222-2222-4222-8222-222222222222';
	private const string BERND  = '33333333-3333-4333-8333-333333333333';

	private string $timeZone;

	protected function setUp(): void
	{
		parent::setUp();
		$this->timeZone = date_default_timezone_get();
		date_default_timezone_set('Europe/Berlin');
		$this->removeReports();
		mkdir(self::runtimeDir() . '/devicelogs', 0775, true);
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '1', 'Reports.server' => 'internal']);

		// 50 is a multizone playlist with 51, 51 has 52 in it, and 52 has 51 again
		foreach ([50 => 'multizone', 51 => 'master', 52 => 'internal', 53 => 'master'] as $id => $mode)
			$this->connection->insert('playlists', ['playlist_id' => $id, 'UID' => 2, 'playlist_mode' => $mode, 'playlist_name' => 'Liste ' . $id]);
		$this->connection->executeStatement('UPDATE playlists SET layout = ? WHERE playlist_id = 50', [serialize(['zones' => [['zone_playlist_id' => 51], ['zone_playlist_id' => 0]]])]);
		foreach ([501 => [51, 'playlist', '52', 'Liste 52'], 502 => [52, 'playlist', '51', 'Liste 51'], 503 => [51, 'template', '1', 'Aktion']] as $id => [$playlistId, $type, $resource, $name])
			$this->connection->insert('playlists_items', ['item_id' => $id, 'playlist_id' => $playlistId, 'UID' => 2, 'item_type' => $type, 'file_resource' => $resource, 'item_name' => $name]);
		$this->setPlayer(1, 'location_name = ?, location_city = ?', 'Zentrale', 'Berlin');
		$this->actingAs(1);
	}

	protected function tearDown(): void
	{
		$this->removeReports();
		date_default_timezone_set($this->timeZone);
		parent::tearDown();
	}

	private function removeReports(): void
	{
		$filesystem = new Filesystem(new LocalFilesystemAdapter(self::runtimeDir()));
		$filesystem->deleteDirectory('devicelogs');
		$filesystem->deleteDirectory('reports');
	}

	/**
	 * @param array<string,list<string>> $players UUID => content ids, a play of 10 seconds each
	 */
	private function takeIn(array $players): void
	{
		if (!is_executable('/usr/local/bin/duckdb'))
			static::markTestSkipped('DuckDB is needed.');

		foreach ($players as $uuid => $contentIds)
		{
			$log = '';
			foreach ($contentIds as $second => $contentId)
				$log .= '<contentPlayed><contentId>' . $contentId . '</contentId><startTime>2026-12-24T09:00:0' . $second . 'Z</startTime><endTime>2026-12-24T09:00:1' . $second . 'Z</endTime></contentPlayed>';
			file_put_contents(self::runtimeDir() . '/devicelogs/playlog-' . $uuid . '.xml', '<report><date>2026-12-24T10:00:00Z</date><player id="' . $uuid . '"><contentPlayLog>' . $log . '</contentPlayLog></player></report>');
		}
		$this->container->get(ReportIngestService::class)->ingest(new DateTimeImmutable('2026-12-24 12:00:00 UTC'));
	}

	private function takeInPlays(): void
	{
		$this->takeIn([
			// 5 and 151 are other playlists, abc is older than the ids of the playlists
			self::ANNA_1 => ['51-503', '51-504-abc', '52-505-abc', '53-506-abc', '5-1-abc', '151-1-abc', 'abc'],
			self::ANNA_2 => ['51-503'],
			self::BERND  => ['52-505-abc', '53-506-abc'],
		]);
	}

	/**
	 * @param array<string,string> $query
	 */
	private function call(string $method, int $playlistId, array $query): ResponseInterface
	{
		$request    = $this->request('GET', '/playlists/reports/' . $playlistId)->withQueryParams($query + ['from' => '2026-12-23', 'until' => '2026-12-24']);
		$controller = $this->container->get(ShowPlaylistReportsController::class);
		$args       = ['playlist_id' => (string) $playlistId];

		return $method === 'show' ? $controller->show($request, $this->newResponse(), $args) : $controller->download($request, $this->newResponse(), $args);
	}

	/**
	 * @param array<string,string> $query
	 * @return array<string,mixed>
	 */
	private function data(int $playlistId, array $query = []): array
	{
		$response = $this->call('show', $playlistId, $query);
		static::assertInstanceOf(PageResponse::class, $response);

		return $response->getTemplateData();
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array<string,int> name => plays
	 */
	private function plays(array $data, string $tab): array
	{
		return array_column($data[$tab][0]['row'] ?? [], 'PLAYS', 'NAME');
	}

	public function testThePlaysOfAPlaylistWithTheNestedOnesOnAllPlayers(): void
	{
		$this->takeInPlays();

		$data = $this->data(50);
		static::assertSame(['abc' => 3, 'Aktion' => 2], $this->plays($data, 'statistics'));
		static::assertSame([0, 5], json_decode($data['statistics'][0]['BARS'], true)['series'][0]['values']);
		static::assertSame(['Annas Player 1', 'Annas Player 2', 'Bernds Player'], array_column($data['filter'][0]['select'][0]['option'], 'LANG_OPTION'));

		static::assertSame(['abc' => 3, 'Aktion' => 2], $this->plays($this->data(51), 'statistics'));
		static::assertSame(['abc' => 2], $this->plays($this->data(53), 'statistics'));
	}

	public function testThePlaysPerPlayer(): void
	{
		$this->takeInPlays();

		$data = $this->data(50, ['tab' => 'players']);
		static::assertSame(['Annas Player 1' => 3, 'Annas Player 2' => 1, 'Bernds Player' => 1], $this->plays($data, 'players'));
		static::assertSame(['Zentrale, Berlin', '0:00:30', '60.0'], array_slice(array_values($data['players'][0]['row'][0]), 2, 1) + [1 => $data['players'][0]['row'][0]['DURATION'], 2 => $data['players'][0]['row'][0]['PERCENT']]);
		static::assertSame([], $data['filter'][0]['select']);

		$link = '/playlists/reports/50?tab=statistics&player_id=1&from=2026-12-23&until=2026-12-24';
		static::assertSame($link, $data['players'][0]['row'][0]['LINK']);
		static::assertStringContainsString('<a href="' . htmlspecialchars($link) . '">Annas Player 1</a>', $this->container->get(AdapterInterface::class)->render('player/reports', $data));

		static::assertSame(['abc' => 2, 'Aktion' => 1], $this->plays($this->data(50, ['player_id' => '1']), 'statistics'));
	}

	public function testAChosenPlayerWithoutAPlayStaysChosen(): void
	{
		$this->takeInPlays();

		$data = $this->data(50, ['player_id' => '4']);
		static::assertArrayNotHasKey('statistics', $data);
		static::assertSame(['Admin Player' => 'selected'], array_filter(array_column($data['filter'][0]['select'][0]['option'], 'SELECTED', 'LANG_OPTION')));
	}

	public function testOnlyThePlayersOfTheUserCount(): void
	{
		$this->takeInPlays();
		// anna owns player 2, player 3 is shared with her, and player 1 is a foreign one
		$this->setPlayer(1, 'UID = 3');
		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 2, 'player', AclSections::EDITOR, true);
		$grants->setUnitRole(1, 2, 'player', 3, AclSections::EDITOR);
		$this->actingAs(2);

		static::assertSame(['Annas Player 2' => 1, 'Bernds Player' => 1], $this->plays($this->data(50, ['tab' => 'players']), 'players'));
		static::assertSame(['Aktion' => 1, 'abc' => 1], $this->plays($this->data(50), 'statistics'));
		// a foreign player can not be chosen
		static::assertSame(['Aktion' => 1, 'abc' => 1], $this->plays($this->data(50, ['player_id' => '1']), 'statistics'));

		$this->actingAs(3);
		static::assertSame('/playlists', $this->call('show', 50, [])->getHeaderLine('Location'));
		static::assertSame('/playlists', $this->call('download', 50, [])->getHeaderLine('Location'));
	}

	public function testTheFiles(): void
	{
		$this->takeInPlays();
		$lines = static fn(ResponseInterface $response): array => array_slice(explode("\r\n", trim($response->getBody()->getContents())), 1);

		$response = $this->call('download', 50, ['player_id' => '1']);
		static::assertSame('attachment; filename="Liste-50-Annas-Player-1-statistics-2026-12-23-2026-12-24.csv"', $response->getHeaderLine('Content-Disposition'));
		static::assertSame(['abc;abc;2;20;66,7', 'Aktion;item503;1;10;33,3'], $lines($response));

		$response = $this->call('download', 50, ['tab' => 'players']);
		static::assertSame('attachment; filename="Liste-50-players-2026-12-23-2026-12-24.csv"', $response->getHeaderLine('Content-Disposition'));
		static::assertSame(['Annas Player 1;Zentrale, Berlin;3;30;60,0', 'Annas Player 2;;1;10;20,0', 'Bernds Player;;1;10;20,0'], $lines($response));
	}

	public function testWithoutPlaysThePageIsEmpty(): void
	{
		foreach (['statistics', 'players'] as $tab)
			static::assertArrayHasKey('empty', $this->data(50, ['tab' => $tab]));
	}

	public function testWhileTheReportsAreOffThereIsNoPage(): void
	{
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '0', 'Reports.server' => 'internal']);

		static::assertSame('/playlists', $this->call('show', 50, [])->getHeaderLine('Location'));
	}

	public function testAnExternalServerWhichIsNotReachable(): void
	{
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '1', 'Reports.server' => 'external', 'Reports.report_server_url' => 'https://reports.example.com', 'Reports.report_api_url' => 'http://127.0.0.1:1', 'Reports.report_api_key' => 'key']);
		static::assertSame([], array_intersect_key($this->data(50), ['statistics' => 1, 'empty' => 1]));
		static::assertSame('/playlists/reports/50?tab=players&from=2026-12-23&until=2026-12-24&player_id=0', $this->call('download', 50, ['tab' => 'players'])->getHeaderLine('Location'));
	}
}
