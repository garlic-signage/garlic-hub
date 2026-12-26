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

use App\Framework\Exceptions\CoreException;
use App\Framework\TemplateEngine\AdapterInterface;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Controller\ShowDeviceManagementController;
use App\Modules\Player\Controller\ShowReportsController;
use App\Modules\Player\Reports\ReportIngestService;
use App\Modules\Player\Scheduler\ConnectLogTask;
use App\Shared\Settings\SettingsService;
use DateTimeImmutable;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;

/**
 * The page /player/reports/{id}: from the files of the player over the real DuckDB to the html.
 */
#[Group('acl')]
class ShowReportsControllerTest extends PlayerControllerTestCase
{
	private const string UUID = '11111111-1111-4111-8111-111111111111';

	private string $timeZone;

	protected function setUp(): void
	{
		parent::setUp();
		$this->timeZone = date_default_timezone_get();
		date_default_timezone_set('Europe/Berlin');
		$this->removeReports();
		mkdir(self::runtimeDir() . '/devicelogs', 0775, true);
		$this->setPlayer(1, 'uuid = ?, model = 6, firmware = ?', self::UUID, 'garlic-android/v2.0.0-devLphilips-FB01.09');
		$this->useReports();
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
	 * @param array<string,string> $changes
	 */
	private function useReports(array $changes = []): void
	{
		$this->container->get(SettingsService::class)->save(1, 'player', $changes + ['Reports.enabled' => '1', 'Reports.server' => 'internal']);
	}

	private function takeIn(string $fileName, string $content): void
	{
		if (!is_executable('/usr/local/bin/duckdb'))
			static::markTestSkipped('DuckDB is needed.');

		file_put_contents(self::runtimeDir() . '/devicelogs/' . $fileName . '.xml', '<report><date>2026-12-24T10:00:00Z</date><player id="' . self::UUID . '">' . $content . '</player></report>');
		$this->container->get(ReportIngestService::class)->ingest(new DateTimeImmutable('2026-12-24 12:00:00 UTC'));
	}

	/**
	 * @param array<string,string> $query
	 */
	private function show(array $query = [], int $playerId = 1): ResponseInterface
	{
		$request = $this->request('GET', '/player/reports/' . $playerId)->withQueryParams($query + ['from' => '2026-12-23', 'until' => '2026-12-24']);

		return $this->container->get(ShowReportsController::class)->show($request, $this->newResponse(), ['player_id' => (string) $playerId]);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function data(ResponseInterface $response): array
	{
		static::assertInstanceOf(PageResponse::class, $response);

		return $response->getTemplateData();
	}

	private function html(ResponseInterface $response): string
	{
		return $this->container->get(AdapterInterface::class)->render('player/reports', $this->data($response));
	}

	private function played(string $contentId, string $start, string $end): string
	{
		return '<contentPlayed><contentId>' . $contentId . '</contentId><startTime>' . $start . '</startTime><endTime>' . $end . '</endTime></contentPlayed>';
	}

	public function testThePlaysAreCountedPerContentAndDay(): void
	{
		$checksum = str_repeat('a', 64);
		$this->connection->insert('mediapool_files', [
			'media_id' => 'm', 'node_id' => 1, 'deleted' => 0, 'UID' => 2, 'upload_time' => '2026-12-01 10:00:00', 'checksum' => $checksum,
			'mimetype' => 'image/jpeg', 'metadata' => '{}', 'filename' => 'Weihnachten & Co.jpg', 'extension' => 'jpg', 'thumb_extension' => 'jpg'
		]);
		$this->takeIn('playlog-a', '<contentPlayLog>'
			. $this->played($checksum, '2026-12-23T10:00:00Z', '2026-12-23T11:00:05Z')
			// already the next day in the time zone of the hub
			. $this->played($checksum, '2026-12-23T23:30:00Z', '2026-12-23T23:30:10Z')
			. $this->played($checksum, '2026-12-24T09:00:00Z', '2026-12-24T09:00:10Z')
			. $this->played('item999', '2026-12-24T09:00:10Z', '2026-12-24T09:00:20Z')
			. $this->played('before', '2026-12-22T22:59:59Z', '2026-12-22T23:00:20Z')
			. '</contentPlayLog>');

		$response = $this->show(['tab' => 'statistics']);
		$played   = $this->data($response)['statistics'][0];

		static::assertSame(['Weihnachten & Co.jpg', 'item999'], array_column($played['row'], 'NAME'));
		static::assertSame([3, 1], array_column($played['row'], 'PLAYS'));
		static::assertSame(['1:00:25', '0:00:10'], array_column($played['row'], 'DURATION'));
		static::assertSame(['75.0', '25.0'], array_column($played['row'], 'PERCENT'));
		static::assertSame([1, 0], array_map(count(...), array_column($played['row'], 'thumbnail')));
		static::assertSame([3, 1], json_decode($played['PIE'], true)['values']);
		static::assertSame(['2026-12-23', '2026-12-24'], json_decode($played['BARS'], true)['labels']);
		static::assertSame([1, 3], json_decode($played['BARS'], true)['series'][0]['values']);
		static::assertStringContainsString('Weihnachten &amp; Co.jpg', $this->html($response));
	}

	public function testAFileCountsOnceForAllItsItems(): void
	{
		$checksum = str_repeat('a', 64);
		$log      = '';
		foreach (['2-18', '2-18', '2-18', 'item18', '2-17-' . $checksum, '2-17-' . $checksum, '2-23-' . $checksum, '5-31-' . $checksum, $checksum] as $second => $contentId)
			$log .= $this->played($contentId, '2026-12-24T09:00:0' . $second . 'Z', '2026-12-24T09:01:0' . $second . 'Z');
		$this->takeIn('playlog-a', '<contentPlayLog>' . $log . '</contentPlayLog>');

		static::assertSame([['aaaaaaaaaaaa…', $checksum, '5', '300', '55,6'], ['item18', 'item18', '4', '240', '44,4']], $this->csv(['tab' => 'statistics']));

		// the file has no name here any more, but the item has one. A spreadsheet must not make a date of 2-18
		$this->connection->insert('playlists_items', ['item_id' => 17, 'playlist_id' => 2, 'UID' => 1, 'item_name' => 'Spot']);
		$plays = $this->csv(['tab' => 'played']);
		static::assertSame(['Spot', '2-17-' . $checksum], array_slice($plays[4], 3));
		static::assertSame(['item18', "'2-18"], array_slice($plays[8], 3));
	}

	public function testTheSinglePlaysAreListedWithTheNewestFirst(): void
	{
		$this->takeIn('playlog-a', '<contentPlayLog>'
			. $this->played('item1', '2026-12-23T23:30:00Z', '2026-12-23T23:30:10Z')
			. $this->played('item2', '2026-12-24T09:00:05Z', '2026-12-24T09:01:20Z')
			. $this->played('item1', '2026-12-24T09:01:20Z', '2026-12-24T09:01:30Z')
			. $this->played('before', '2026-12-22T22:59:59Z', '2026-12-22T23:00:20Z')
			. '</contentPlayLog>');

		$response = $this->show();
		$data     = $this->data($response);

		static::assertSame([
			['item1', '2026-12-24 10:01:20', '2026-12-24 10:01:30', '0:00:10'],
			['item2', '2026-12-24 10:00:05', '2026-12-24 10:01:20', '0:01:15'],
			['item1', '2026-12-24 00:30:00', '2026-12-24 00:30:10', '0:00:10'],
		], array_map(static fn(array $row): array => [$row['NAME'], $row['START'], $row['END'], $row['DURATION']], $data['played'][0]['row']));
		static::assertSame([], $data['pager']);
		static::assertStringContainsString('2026-12-24 10:01:20', $this->html($response));
	}

	public function testMoreThanAHundredPlaysHavePages(): void
	{
		$log = '';
		for ($second = 0; $second < 101; $second++)
			$log .= $this->played('item' . $second, gmdate('Y-m-d\TH:i:s\Z', 1798102800 + $second), gmdate('Y-m-d\TH:i:s\Z', 1798102801 + $second));
		$this->takeIn('playlog-a', '<contentPlayLog>' . $log . '</contentPlayLog>');

		$first = $this->data($this->show());
		static::assertCount(100, $first['played'][0]['row']);
		static::assertSame([1, 2, []], [$first['pager'][0]['PAGE'], $first['pager'][0]['PAGES'], $first['pager'][0]['previous']]);
		static::assertSame('/player/reports/1?tab=played&from=2026-12-23&until=2026-12-24&page=2', $first['pager'][0]['next'][0]['LINK']);

		$response = $this->show(['page' => '2']);
		static::assertSame(['item0'], array_column($this->data($response)['played'][0]['row'], 'NAME'));
		static::assertStringContainsString('2 / 2', $this->html($response));
	}

	/**
	 * @param array<string,string> $query
	 */
	private function download(array $query, int $playerId = 1): ResponseInterface
	{
		$request = $this->request('GET', '/player/reports/' . $playerId . '/csv')->withQueryParams($query + ['from' => '2026-12-23', 'until' => '2026-12-24']);

		return $this->container->get(ShowReportsController::class)->download($request, $this->newResponse(), ['player_id' => (string) $playerId]);
	}

	/**
	 * @param array<string,string> $query
	 * @return list<list<string|null>> the rows without the titles
	 */
	private function csv(array $query): array
	{
		$response = $this->download($query);
		static::assertSame(200, $response->getStatusCode());
		static::assertSame('text/csv; charset=utf-8', $response->getHeaderLine('Content-Type'));

		$content = $response->getBody()->getContents();
		static::assertStringStartsWith("\xEF\xBB\xBF", $content);
		$file = fopen('php://memory', 'w+');
		static::assertIsResource($file);
		fwrite($file, substr($content, 3));
		rewind($file);
		$rows = [];
		while (is_array($row = fgetcsv($file, separator: ';', escape: '')))
			$rows[] = $row;
		static::assertSame([count($rows[0])], array_values(array_unique(array_map(count(...), $rows))));

		return array_slice($rows, 1);
	}

	public function testTheFileHasAllPlaysOfThePeriod(): void
	{
		$log = $this->played('=1+1', '2026-12-24T09:00:05Z', '2026-12-24T09:01:20Z') . $this->played('a;"b', '2026-12-24T09:00:00Z', '2026-12-24T09:00:05Z') . $this->played('before', '2026-12-22T22:59:59Z', '2026-12-22T23:00:20Z');
		for ($second = 0; $second < 450; $second++)
			$log .= $this->played('item1', gmdate('Y-m-d\TH:i:s\Z', 1798059600 + $second), gmdate('Y-m-d\TH:i:s\Z', 1798059601 + $second));
		$this->takeIn('playlog-a', '<contentPlayLog>' . $log . '</contentPlayLog>');
		$this->connection->update('player', ['player_name' => 'Köln "1"/x'], ['player_id' => 1]);

		$rows = $this->csv(['tab' => 'played', 'page' => '2']);
		static::assertCount(452, $rows);
		// a spreadsheet must not run the name of a player's content
		static::assertSame(['2026-12-24 10:00:05', '2026-12-24 10:01:20', '75', "'=1+1", "'=1+1"], $rows[0]);
		static::assertSame('a;"b', $rows[1][4]);
		static::assertSame('attachment; filename="K-ln-1-x-played-2026-12-23-2026-12-24.csv"', $this->download([])->getHeaderLine('Content-Disposition'));

		static::assertSame([['item1', '450', '450', '99,6'], ["'=1+1", '1', '75', '0,2']], array_map(static fn(array $row): array => [$row[1], $row[2], $row[3], $row[4]], array_slice($this->csv(['tab' => 'statistics']), 0, 2)));
	}

	public function testTheFilesOfTheOtherTabs(): void
	{
		$event = static fn(string $type, string $name): string => '<event><eventType>' . $type . '</eventType><eventTime>2026-12-24T09:00:00Z</eventTime><eventSource>core</eventSource><eventName>' . $name . '</eventName><metadata><meta name="file" content="a.jpg"/><meta name="code" content="7"/></metadata></event>';
		$this->takeIn('event-a', '<playerEventLog>' . $event('INFORMATIONAL', 'start') . $event('ERROR', 'load') . '</playerEventLog>');
		static::assertCount(2, $this->csv(['tab' => 'events']));
		static::assertSame([['2026-12-24 10:00:00', 'error', 'core', 'load', 'file: a.jpg, code: 7']], $this->csv(['tab' => 'events', 'min_type' => 'error']));

		$this->takeIn('system-' . self::UUID, '<systemInfo><systemStartTime>2026-12-24T08:00:00Z</systemStartTime><systemTimeZone>UTC</systemTimeZone><cpuUsage>31%</cpuUsage></systemInfo>');
		static::assertSame([['2026-12-24 11:00:00', '2026-12-24 09:00:00', 'UTC', '31', '', '', '', '0', '0', '']], $this->csv(['tab' => 'system']));

		$this->takeIn('inventory-' . self::UUID, '<contentDirectory><objectInfo><object id="a"><resourceURI>http://hub/a.jpg</resourceURI><state>TRANSFER</state><contentLength>1048576</contentLength><transferLength>262144</transferLength></object></objectInfo></contentDirectory>');
		static::assertSame([['a.jpg', $this->text('inventory_transfer'), '1048576', '262144']], $this->csv(['tab' => 'inventory']));

		$this->connect([['2026-12-01 05:00', '2026-12-01 06:00'], ['2026-12-01 08:00', '2026-12-01 23:00']]);
		static::assertSame([['2026-12-01 07:00:00', '2026-12-01 09:00:00', '7200']], $this->csv(['tab' => 'connection', 'from' => '2026-12-01', 'until' => '2026-12-01']));
	}

	#[DataProvider('tabs')]
	public function testAPlayerWithoutReportsHasAFileWithTheTitles(string $tab): void
	{
		static::assertSame([], $this->csv(['tab' => $tab]));
	}

	public function testThereIsNoFileWithoutTheRightsOrAnAnswer(): void
	{
		$this->useReports(['Reports.server' => 'external', 'Reports.report_server_url' => 'https://reports.example.com', 'Reports.report_api_url' => 'http://127.0.0.1:1', 'Reports.report_api_key' => 'key']);
		static::assertSame('/player/reports/1?tab=events&from=2026-12-23&until=2026-12-24&min_type=error', $this->download(['tab' => 'events', 'min_type' => 'error'])->getHeaderLine('Location'));

		$this->actingAs(2);
		static::assertSame('/player', $this->download([], 3)->getHeaderLine('Location'));
	}

	public function testMoreContentsThanColoursAreTheRest(): void
	{
		$log = '';
		for ($content = 1; $content <= 10; $content++)
			$log .= str_repeat($this->played('item' . $content, '2026-12-24T09:00:00Z', '2026-12-24T09:00:10Z'), 11 - $content);
		$this->takeIn('playlog-a', '<contentPlayLog>' . $log . '</contentPlayLog>');

		$played = $this->data($this->show(['tab' => 'statistics']))['statistics'][0];
		$pie    = json_decode($played['PIE'], true);

		static::assertCount(10, $played['row']);
		static::assertSame([10, 9, 8, 7, 6, 5, 4, 3, 3], $pie['values']);
		static::assertSame($this->text('reports_others'), $pie['labels'][8]);
		static::assertTrue($pie['has_others']);
	}

	public function testTheEventsAreFilteredByTheirSeverity(): void
	{
		$event = static fn(string $type, string $name): string => '<event><eventType>' . $type . '</eventType><eventTime>2026-12-24T09:00:00Z</eventTime><eventSource>core</eventSource><eventName>' . $name . '</eventName><metadata><meta name="file" content="a.jpg"/></metadata></event>';
		$this->takeIn('event-a', '<playerEventLog>' . $event('INFORMATIONAL', 'start') . $event('ERROR', 'load') . $event('FATAL', 'crash') . '</playerEventLog>');

		static::assertCount(3, $this->data($this->show(['tab' => 'events']))['events'][0]['row']);

		$response = $this->show(['tab' => 'events', 'min_type' => 'error']);
		$rows     = $this->data($response)['events'][0]['row'];
		static::assertSame(['load', 'crash'], array_column($rows, 'NAME'));
		static::assertSame(['2026-12-24 10:00', 'file: a.jpg'], [$rows[0]['TIME'], $rows[0]['DETAILS']]);
		static::assertStringContainsString('<option value="error" selected>', $this->html($response));
	}

	public function testTheSystemHasOnlyTheChartsThePlayerHasValuesFor(): void
	{
		$this->takeIn('system-' . self::UUID, '<systemInfo><systemStartTime>2026-12-24T08:00:00Z</systemStartTime><systemTimeZone>UTC</systemTimeZone><cpuUsage>31%</cpuUsage></systemInfo>');

		$system = $this->data($this->show(['tab' => 'system']))['system'][0];
		static::assertSame(['2026-12-24 11:00', '2026-12-24 09:00', 'UTC'], array_slice(array_column($system['value'], 'VALUE'), 0, 3));
		static::assertSame(['CPU (%)'], array_column($system['chart'], 'TITLE'));
		static::assertSame([31], json_decode($system['chart'][0]['CHART'], true)['series'][0]['values']);
	}

	public function testTheSystemShowsTheDeviceOfTheLastReport(): void
	{
		$this->takeIn('system-' . self::UUID, '<systemInfo><systemStartTime>2026-12-24T08:00:00Z</systemStartTime><systemTimeZone>UTC</systemTimeZone>'
			. '<network><interface id="eth0"><type>ethernet</type><mac>00:11:22:33:44:55</mac><ip>192.0.2.7</ip><netmask>255.255.255.0</netmask><ip_v6>2001:db8::1</ip_v6><ip_v6>2001:db8::2</ip_v6></interface></network>'
			. '<configuration><modelInfo><prop name="modelName" value="X1"/><prop name="PCB" value="b&lt;2"/><prop name="option" value=""/></modelInfo>'
			. '<factoryDefault><prop name="display.brightness" value="50%"/></factoryDefault>'
			. '<userPref><prop name="display.brightness" value="80%"/><prop name="net.wifi.password" value="hidden"/><prop name="garlic.uptime.player" value="3725"/><prop name="garlic.memory.player" value="1048576"/></userPref></configuration></systemInfo>'
			. '<hardwareInfo><hardware id="display:0"><prop name="modelName" value="D1"/></hardware></hardwareInfo>');

		$response = $this->show(['tab' => 'system']);
		$device   = $this->data($response)['device'][0];

		static::assertSame('2026-12-24 11:00', $device['REPORTED_AT']);
		static::assertSame([['X1', 'b<2', 'D1'], ['1:02:05', '1.0 MB'], ['80%']], array_map(static fn(array $group): array => array_column($group['row'], 'VALUE'), $device['group']));
		static::assertSame([$this->text('model'), 'PCB', 'display:0 modelName'], array_column($device['group'][0]['row'], 'NAME'));
		static::assertSame(['NAME' => 'eth0', 'TYPE' => 'ethernet', 'MAC' => '00:11:22:33:44:55', 'IP' => '192.0.2.7', 'NETMASK' => '255.255.255.0', 'IPV6' => "2001:db8::1\n2001:db8::2"], $device['network'][0]['row'][0]);
		static::assertStringContainsString('<td>b&lt;2</td>', $this->html($response));

		// the last report is there for every period
		$data = $this->data($this->show(['tab' => 'system', 'from' => '2026-12-01', 'until' => '2026-12-02']));
		static::assertArrayHasKey('empty', $data);
		static::assertArrayHasKey('device', $data);
	}

	/**
	 * @param list<array{string,string}> $times from, until
	 */
	private function connect(array $times, int $refresh = 300): void
	{
		if (!is_executable('/usr/local/bin/duckdb'))
			static::markTestSkipped('DuckDB is needed.');

		$directory = self::runtimeDir() . '/reports/connects';
		if (!is_dir($directory))
			mkdir($directory, 0775, true);
		foreach ($times as [$from, $until])
		{
			for ($time = (int) strtotime($from . ' UTC'); $time <= (int) strtotime($until . ' UTC'); $time += $refresh)
				file_put_contents($directory . '/' . gmdate('Y-m-d-Hi', $time) . '.jsonl', json_encode(['player_id' => self::UUID, 'connected_at' => gmdate('Y-m-d\TH:i:s\Z', $time), 'refresh' => $refresh]) . "\n", FILE_APPEND);
		}
		$this->container->get(ConnectLogTask::class)->run();
	}

	public function testTheConnectionHasTheOutagesAndTheAvailabilityPerDay(): void
	{
		// the days are the ones of Berlin
		$this->connect([['2026-11-29 20:00', '2026-12-01 05:00'], ['2026-12-01 11:00', '2026-12-02 22:55'], ['2026-12-03 23:00', '2026-12-04 23:00']]);

		$connection = $this->data($this->show(['tab' => 'connection', 'from' => '2026-12-01', 'until' => '2026-12-04']))['connection'][0];

		static::assertSame([
			['FROM' => '2026-12-02 23:55', 'UNTIL' => '2026-12-04 00:00', 'DURATION' => '24:05:00'],
			['FROM' => '2026-12-01 06:00', 'UNTIL' => '2026-12-01 12:00', 'DURATION' => '6:00:00'],
		], $connection['outages'][0]['row']);
		static::assertSame([75, 99.6, 0, 100], json_decode($connection['CHART'], true)['series'][0]['values']);
		static::assertSame('68.6 %', $connection['AVAILABLE']);
	}

	public function testAPlayerWhichIsGoneSinceBeforeThePeriodIsNotAvailable(): void
	{
		$this->connect([['2026-11-01 10:00', '2026-11-01 12:00']]);

		$connection = $this->data($this->show(['tab' => 'connection', 'from' => '2026-12-01', 'until' => '2026-12-02']))['connection'][0];
		static::assertSame(['2026-11-01 13:00', '–'], [$connection['outages'][0]['row'][0]['FROM'], $connection['outages'][0]['row'][0]['UNTIL']]);
		static::assertSame('0.0 %', $connection['AVAILABLE']);
	}

	public function testBeforeItsFirstConnectAPlayerIsNotMissed(): void
	{
		$this->connect([['2026-12-02 11:00', '2026-12-03 23:00']]);

		$connection = $this->data($this->show(['tab' => 'connection', 'from' => '2026-12-01', 'until' => '2026-12-03']))['connection'][0];
		static::assertSame([], $connection['outages']);
		static::assertSame([null, 100, 100], json_decode($connection['CHART'], true)['series'][0]['values']);
	}

	public function testTheInventoryStartsWithWhatIsStillLoaded(): void
	{
		$file = static fn(string $name, string $state, int $transferred): string => '<object id="' . $name . '"><resourceURI>http://hub/' . $name . '.jpg</resourceURI><state>' . $state . '</state><contentLength>1048576</contentLength><transferLength>' . $transferred . '</transferLength></object>';
		$this->takeIn('inventory-' . self::UUID, '<contentDirectory><objectInfo>' . $file('a', 'COMPLETE', 1048576) . $file('b', 'TRANSFER', 262144) . '</objectInfo></contentDirectory>');

		$data = $this->data($this->show(['tab' => 'inventory']));
		static::assertSame([], $data['filter']);
		static::assertSame(['b.jpg', 'a.jpg'], array_column($data['inventory'][0]['row'], 'NAME'));
		static::assertSame([$this->text('inventory_transfer') . ' 25 %', $this->text('inventory_complete')], array_column($data['inventory'][0]['row'], 'STATE'));
		static::assertSame('1.0 MB', $data['inventory'][0]['row'][0]['SIZE']);
	}

	public function testTheDeviceManagementShowsWhatBecameOfTheCommands(): void
	{
		$task = static fn(string $id, string $time, string $state): string => '<task id="' . $id . '"><lastUpdateTime>' . $time . '</lastUpdateTime><state>' . $state . '</state></task>';
		$this->takeIn('task_execution-' . self::UUID, '<taskState>' . $task('reboot123abc', '2026-12-24T09:00:00Z', 'COMPLETED') . $task('clearcache123abc', '2026-12-24T09:05:00Z', 'ABORTED') . $task('4711', '2026-12-24T09:00:00Z', 'COMPLETED') . '</taskState>');

		$response = $this->container->get(ShowDeviceManagementController::class)->show($this->request('GET', '/player/device-management/1'), $this->newResponse(), ['player_id' => '1']);

		static::assertInstanceOf(PageResponse::class, $response);
		static::assertSame([
			['COMMAND' => 'clear_cache', 'TIME' => '2026-12-24 10:05', 'LANG_COMMAND' => $this->text('command_clear_cache'), 'LANG_STATE' => $this->text('execution_aborted')],
			['COMMAND' => 'reboot', 'TIME' => '2026-12-24 10:00', 'LANG_COMMAND' => $this->text('command_reboot'), 'LANG_STATE' => $this->text('execution_completed')],
		], $response->getTemplateData()['commands'][0]['executions'][0]['execution']);
		// beside its button
		static::assertSame([$this->text('execution_completed') . ': 2026-12-24 10:00', '', $this->text('execution_aborted') . ': 2026-12-24 10:05'], array_column($response->getTemplateData()['commands'][0]['command'], 'STATE'));
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function tabs(): array
	{
		return ['played' => ['played'], 'statistics' => ['statistics'], 'events' => ['events'], 'system' => ['system'], 'connection' => ['connection'], 'inventory' => ['inventory']];
	}

	#[DataProvider('tabs')]
	public function testAPlayerWithoutReportsHasEmptyTabs(string $tab): void
	{
		$data = $this->data($this->show(['tab' => $tab]));

		static::assertSame($this->text('reports_empty'), $data['empty'][0]['LANG_EMPTY']);
		static::assertSame(['played', 'statistics', 'events', 'system', 'connection', 'inventory'][array_search('active', array_column($data['tabs'], 'ACTIVE'), true)], $tab);
	}

	public function testAnExternalServerWithoutItsApiLeavesTheInventory(): void
	{
		$this->useReports(['Reports.server' => 'external', 'Reports.report_server_url' => 'https://reports.example.com', 'Reports.report_api_url' => '']);

		static::assertSame([$this->text('reports_inventory')], array_column($this->data($this->show())['tabs'], 'LANG_MODULE'));
	}

	public function testAnExternalServerWhichIsNotReachableIsAMessage(): void
	{
		$this->useReports(['Reports.server' => 'external', 'Reports.report_server_url' => 'https://reports.example.com', 'Reports.report_api_url' => 'http://127.0.0.1:1', 'Reports.report_api_key' => 'key']);

		$data = $this->data($this->show());
		static::assertCount(6, $data['tabs']);
		static::assertArrayNotHasKey('played', $data);

		// the connects wait for it
		$directory = self::runtimeDir() . '/reports/connects/' . gmdate('Y-m-d-His') . '-abcd';
		mkdir($directory, 0775, true);
		file_put_contents($directory . '/a.jsonl', '{"player_id": "a", "connected_at": "2026-12-24T10:00:00Z", "refresh": 300}');
		try
		{
			$this->container->get(ConnectLogTask::class)->run();
			static::fail('The task has to fail.');
		}
		catch (CoreException)
		{
			static::assertFileExists($directory . '/a.jsonl');
		}
	}

	public function testOnlyWhoMayEditThePlayerSeesItsReports(): void
	{
		static::assertSame('/player', $this->show(playerId: 99)->getHeaderLine('Location'));
		$this->actingAs(2);
		static::assertSame('/player', $this->show(playerId: 3)->getHeaderLine('Location'));

		$this->actingAs(1);
		static::assertInstanceOf(PageResponse::class, $this->show());
	}

	public function testThereIsNoPageWhileTheReportsAreOff(): void
	{
		$this->container->get(SettingsService::class)->save(1, 'player', []);

		static::assertSame('/player', $this->show()->getHeaderLine('Location'));
	}
}
