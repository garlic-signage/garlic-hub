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
use App\Modules\Player\Controller\ShowMediaReportsController;
use App\Modules\Player\Reports\ReportIngestService;
use App\Shared\Settings\SettingsService;
use DateTimeImmutable;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;

/**
 * The page /mediapool/reports/{id}: the plays of a file in every playlist on all players, over the real DuckDB.
 */
#[Group('acl')]
class ShowMediaReportsControllerTest extends PlayerControllerTestCase
{
	/** urlaub.jpg of anna */
	private const string MEDIUM   = '11111111-1111-4111-8111-111111111111';
	private const string CHECKSUM = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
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

		$this->loadFixture('mediapool/nodes.sql');
		$this->loadFixture('mediapool/files.sql');
		$this->connection->insert('playlists', ['playlist_id' => 50, 'UID' => 2, 'playlist_mode' => 'master', 'playlist_name' => 'Aktion']);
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
			// two items of playlist 50, a deleted playlist and an older id
			self::ANNA_1 => ['50-1-' . self::CHECKSUM, '50-2-' . self::CHECKSUM, '99-3-' . self::CHECKSUM, self::CHECKSUM, '50-4-bbbb', '50-5'],
			self::ANNA_2 => ['50-4-bbbb'],
			self::BERND  => ['50-1-' . self::CHECKSUM],
		]);
	}

	/**
	 * @param array<string,string> $query
	 */
	private function call(string $method, array $query = [], string $mediaId = self::MEDIUM): ResponseInterface
	{
		$request    = $this->request('GET', '/mediapool/reports/' . $mediaId)->withQueryParams($query + ['from' => '2026-12-23', 'until' => '2026-12-24']);
		$controller = $this->container->get(ShowMediaReportsController::class);
		$args       = ['media_id' => $mediaId];

		return $method === 'show' ? $controller->show($request, $this->newResponse(), $args) : $controller->download($request, $this->newResponse(), $args);
	}

	/**
	 * @param array<string,string> $query
	 * @return array<string,mixed>
	 */
	private function data(array $query = []): array
	{
		$response = $this->call('show', $query);
		static::assertInstanceOf(PageResponse::class, $response);

		return $response->getTemplateData();
	}

	/**
	 * @return array<string,int> name => plays
	 */
	private function plays(string $tab): array
	{
		return array_column($this->data(['tab' => $tab])[$tab][0]['row'] ?? [], 'PLAYS', 'NAME');
	}

	public function testThePlayersWithTheirPlaysOverTheTime(): void
	{
		$this->takeInPlays();

		$data = $this->data();
		static::assertSame($this->text('device_management_reports') . ': urlaub.jpg', $data['LANG_PAGE_HEADER']);
		static::assertSame(['Annas Player 1' => 4, 'Bernds Player' => 1], array_column($data['players'][0]['row'], 'PLAYS', 'NAME'));
		static::assertSame('Zentrale, Berlin', $data['players'][0]['row'][0]['LOCATION']);
		static::assertSame('/player/reports/1?tab=statistics&from=2026-12-23&until=2026-12-24', $data['players'][0]['row'][0]['LINK']);
		static::assertSame([0, 5], json_decode($data['players'][0]['chart'][0]['BARS'], true)['series'][0]['values']);
		static::assertStringContainsString('data-chart=', $this->container->get(AdapterInterface::class)->render('player/reports', $data));
	}

	public function testThePlaylistsAndThePlaysWithoutOne(): void
	{
		$this->takeInPlays();

		static::assertSame(['Aktion' => 3, '#99' => 1, $this->text('reports_no_playlist') => 1], $this->sorted($this->plays('playlists')));
	}

	/**
	 * @param array<string,int> $plays
	 * @return array<string,int> the ones with the same number in a fixed order
	 */
	private function sorted(array $plays): array
	{
		uksort($plays, static fn(string $a, string $b): int => [$plays[$b], $a] <=> [$plays[$a], $b]);

		return $plays;
	}

	public function testOnlyThePlayersOfTheUserCount(): void
	{
		$this->takeInPlays();
		$this->actingAs(2);

		static::assertSame(['Annas Player 1' => 4], $this->plays('players'));
		static::assertSame(2, $this->plays('playlists')['Aktion']);
	}

	public function testWhoMayNotSeeTheFileGetsNoReports(): void
	{
		$this->actingAs(3);
		foreach (['show', 'download'] as $method)
		{
			static::assertSame('/mediapool', $this->call($method)->getHeaderLine('Location'));
			static::assertSame('/mediapool', $this->call($method, [], '99999999-9999-4999-8999-999999999999')->getHeaderLine('Location'));
		}
	}

	public function testTheFiles(): void
	{
		$this->takeInPlays();
		$lines = static fn(ResponseInterface $response): array => array_slice(explode("\r\n", trim($response->getBody()->getContents())), 1);

		$response = $this->call('download');
		static::assertSame('attachment; filename="urlaub-jpg-players-2026-12-23-2026-12-24.csv"', $response->getHeaderLine('Content-Disposition'));
		static::assertSame(['Annas Player 1;Zentrale, Berlin;4;40;80,0', 'Bernds Player;;1;10;20,0'], $lines($response));

		$rows = $lines($this->call('download', ['tab' => 'playlists']));
		static::assertCount(3, $rows);
		static::assertSame('Aktion;50;3;30;60,0', $rows[0]);
		static::assertContains('#99;99;1;10;20,0', $rows);
		static::assertContains($this->text('reports_no_playlist') . ';;1;10;20,0', $rows);
	}

	public function testWithoutPlaysThePageIsEmpty(): void
	{
		foreach (['players', 'playlists'] as $tab)
			static::assertArrayHasKey('empty', $this->data(['tab' => $tab]));
	}

	public function testWhileTheReportsAreOffThereIsNoPage(): void
	{
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '0', 'Reports.server' => 'internal']);

		static::assertSame('/mediapool', $this->call('show')->getHeaderLine('Location'));
	}

	public function testAnExternalServerWhichIsNotReachable(): void
	{
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '1', 'Reports.server' => 'external', 'Reports.report_server_url' => 'https://reports.example.com', 'Reports.report_api_url' => 'http://127.0.0.1:1', 'Reports.report_api_key' => 'key']);

		static::assertSame([], array_intersect_key($this->data(), ['players' => 1, 'empty' => 1]));
		static::assertSame('/mediapool/reports/' . self::MEDIUM . '?tab=playlists&from=2026-12-23&until=2026-12-24', $this->call('download', ['tab' => 'playlists'])->getHeaderLine('Location'));
	}
}
