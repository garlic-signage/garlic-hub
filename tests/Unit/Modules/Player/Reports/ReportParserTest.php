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

namespace Tests\Unit\Modules\Player\Reports;

use App\Framework\Xml\XmlParsingException;
use App\Modules\Player\Reports\ReportParser;
use App\Modules\Player\Reports\ReportType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('units')]
class ReportParserTest extends TestCase
{
	private string $file;

	protected function setUp(): void
	{
		$this->file = (string) tempnam(sys_get_temp_dir(), 'report');
	}

	protected function tearDown(): void
	{
		unlink($this->file);
	}

	/**
	 * @return list<array<string,mixed>>
	 * @throws XmlParsingException
	 */
	private function parse(ReportType $type, string $content): array
	{
		file_put_contents($this->file, '<?xml version="1.0"?><report xmlns="http://example.com/reports"><date>2026-12-24T10:00:00Z</date><player id="uuid-1">' . $content . '</player></report>');

		return iterator_to_array(new ReportParser()->parse($type, $this->file), false);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testPlaylogTimesAreConvertedToUtc(): void
	{
		$rows = $this->parse(ReportType::PLAYLOG, '<contentPlayLog><contentPlayed><contentId>42</contentId><startTime>2026-12-24T00:30:00+0200</startTime><endTime>2026-12-24T00:30:10+02:00</endTime></contentPlayed></contentPlayLog>');

		static::assertSame([['player_id' => 'uuid-1', 'content_id' => '42', 'start_time' => '2026-12-23 22:30:00', 'end_time' => '2026-12-23 22:30:10']], $rows);
		static::assertSame('uuid-1', new ReportParser()->playerId($this->file));
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testEventWithMetadata(): void
	{
		$rows = $this->parse(ReportType::EVENT, '<playerEventLog><event><eventType>ERROR</eventType><eventTime>2026-12-24T09:00:00Z</eventTime><eventSource>downloader</eventSource><eventName>failed</eventName><metadata><meta name="url" content="a &amp; b"/></metadata></event></playerEventLog>');

		static::assertCount(1, $rows);
		static::assertSame('error', $rows[0]['event_type']);
		static::assertEquals((object) ['url' => 'a & b'], $rows[0]['metadata']);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testSystemReportWithTheTimeZoneOfOlderPlayers(): void
	{
		$rows = $this->parse(ReportType::SYSTEM, '<systemInfo><systemStartTime>2026-12-24T08:00:00Z</systemStartTime><timeZone>Europe/Berlin</timeZone><totalCapacity>1000</totalCapacity><totalFreeSpace>400</totalFreeSpace><cpuUsage>31%</cpuUsage><cpuTemperature>52°C</cpuTemperature><memoryTotal>2000</memoryTotal></systemInfo>');

		static::assertSame([[
			'player_id' => 'uuid-1', 'reported_at' => '2026-12-24 10:00:00', 'system_start' => '2026-12-24 08:00:00', 'time_zone' => 'Europe/Berlin',
			'disk_total' => 1000, 'disk_free' => 400, 'cpu_usage' => 31, 'cpu_temperature' => 52,
			'memory_total' => 2000, 'memory_used' => null, 'hdmi_output' => ''
		]], $rows);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testInventory(): void
	{
		$rows = $this->parse(ReportType::INVENTORY, '<contentDirectory><objectInfo><object id="1"><resourceURI>http://hub/a.jpg</resourceURI><state>TRANSFER</state><contentLength>100</contentLength><transferLength>30</transferLength></object></objectInfo></contentDirectory>');

		static::assertSame([['resource_uri' => 'http://hub/a.jpg', 'state' => 'transfer', 'file_size' => 100, 'transferred_size' => 30, 'last_modified' => null]], $rows);
	}

	#[DataProvider('provideBrokenReports')]
	public function testABrokenReportIsRefused(ReportType $type, string $content, string $reason): void
	{
		$this->expectException(XmlParsingException::class);
		$this->expectExceptionMessage($reason);

		$this->parse($type, $content);
	}

	/**
	 * @return array<string,array{ReportType, string, string}> with the reason in the log
	 */
	public static function provideBrokenReports(): array
	{
		return [
			'another report'   => [ReportType::PLAYLOG, '<playerEventLog/>', 'The report has no contentPlayLog.'],
			'not closed'       => [ReportType::PLAYLOG, '<contentPlayLog>', 'The report is no valid XML: '],
			'a field missing'  => [ReportType::PLAYLOG, '<contentPlayLog><contentPlayed><contentId>1</contentId></contentPlayed></contentPlayLog>', 'An entry of the report has no startTime.'],
			'no time'          => [ReportType::EXECUTION, '<taskState><task id="1"><lastUpdateTime>yesterday</lastUpdateTime><state>DONE</state></task></taskState>', 'An entry of the report has no valid time: yesterday'],
		];
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testADocumentTypeIsRefused(): void
	{
		file_put_contents($this->file, '<!DOCTYPE r [<!ENTITY e SYSTEM "file:///etc/passwd">]><report><player id="&e;"/></report>');

		$this->expectException(XmlParsingException::class);
		new ReportParser()->playerId($this->file);
	}

	/**
	 * Some players write the values into lines of their own.
	 *
	 * @throws XmlParsingException
	 */
	public function testSpacesAroundTheValuesDoNotCount(): void
	{
		file_put_contents($this->file, "<report><date>\n 2026-12-24T10:00:00Z\n </date><player id=' uuid-1 '><systemInfo><systemStartTime> 2026-12-24T08:00:00Z </systemStartTime><systemTimeZone>\n UTC\n </systemTimeZone></systemInfo></player></report>");

		$row = iterator_to_array(new ReportParser()->parse(ReportType::SYSTEM, $this->file), false)[0];

		static::assertSame('uuid-1', new ReportParser()->playerId($this->file));
		static::assertSame(['uuid-1', '2026-12-24 10:00:00', '2026-12-24 08:00:00', 'UTC'], [$row['player_id'], $row['reported_at'], $row['system_start'], $row['time_zone']]);
	}

	/**
	 * Without a number the disk is 0, everything else unknown.
	 *
	 * @throws XmlParsingException
	 */
	public function testSystemReportWithAndWithoutNumbers(): void
	{
		$start = '<systemStartTime>2026-12-24T08:00:00Z</systemStartTime><systemTimeZone>UTC</systemTimeZone>';
		$rows  = $this->parse(ReportType::SYSTEM,
			'<systemInfo>' . $start . '<totalCapacity>unknown</totalCapacity><cpuUsage>v12</cpuUsage></systemInfo>' .
			'<systemInfo>' . $start . '<cpuTemperature>-5°C</cpuTemperature><memoryUsed>700</memoryUsed><hdmiOutput>on</hdmiOutput></systemInfo>'
		);

		static::assertCount(2, $rows);
		static::assertSame([0, 0, null, null, ''], [$rows[0]['disk_total'], $rows[0]['disk_free'], $rows[0]['cpu_usage'], $rows[0]['memory_used'], $rows[0]['hdmi_output']]);
		static::assertSame([-5, 700, 'on'], [$rows[1]['cpu_temperature'], $rows[1]['memory_used'], $rows[1]['hdmi_output']]);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testEveryEventHasItsOwnFieldsAndMetadata(): void
	{
		$rows = $this->parse(ReportType::EVENT, '<playerEventLog>' .
			'<event><eventType>ERROR</eventType><eventTime>2026-12-24T09:00:00Z</eventTime><eventSource>downloader</eventSource><eventName>failed</eventName><metadata><meta name="url" content="a"/><meta name="code" content="404"/><meta name="empty"/></metadata></event>' .
			'<event><eventType>Info</eventType><eventTime>2026-12-24T09:01:00Z</eventTime><eventSource>player</eventSource><eventName>started</eventName></event></playerEventLog>');

		static::assertSame([
			['player_id' => 'uuid-1', 'event_time' => '2026-12-24 09:00:00', 'event_type' => 'error', 'event_source' => 'downloader', 'event_name' => 'failed', 'metadata' => ['url' => 'a', 'code' => '404', 'empty' => '']],
			['player_id' => 'uuid-1', 'event_time' => '2026-12-24 09:01:00', 'event_type' => 'info', 'event_source' => 'player', 'event_name' => 'started', 'metadata' => []],
		], array_map(static fn(array $row): array => array_replace($row, ['metadata' => (array) $row['metadata']]), $rows));
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testTaskExecution(): void
	{
		$rows = $this->parse(ReportType::EXECUTION, '<taskState><task id=" task-7 "><lastUpdateTime>2026-12-24T09:00:00Z</lastUpdateTime><state>COMPLETED</state></task></taskState>');

		static::assertSame([['player_id' => 'uuid-1', 'task_id' => 'task-7', 'updated_at' => '2026-12-24 09:00:00', 'state' => 'completed']], $rows);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testInventoryOfAFileWithoutSizes(): void
	{
		$rows = $this->parse(ReportType::INVENTORY, '<contentDirectory><object><resourceURI>http://hub/a.jpg</resourceURI><state>OK</state><lastModified>2026-12-24T09:00:00Z</lastModified></object></contentDirectory>');

		static::assertSame([['resource_uri' => 'http://hub/a.jpg', 'state' => 'ok', 'file_size' => 0, 'transferred_size' => 0, 'last_modified' => '2026-12-24 09:00:00']], $rows);
	}

	/**
	 * @return array<string,array{string, string}> the time of the player, the time in UTC
	 */
	public static function provideTimes(): array
	{
		return [
			'a fraction'          => ['2026-12-24T10:00:00.123Z', '2026-12-24 10:00:00'],
			'without a time zone' => ['2026-12-24 10:00:00', '2026-12-24 10:00:00'],
			'half an hour'        => ['2026-12-24T10:00:00+05:30', '2026-12-24 04:30:00'],
		];
	}

	/**
	 * @throws XmlParsingException
	 */
	#[DataProvider('provideTimes')]
	public function testTheFormatsOfATime(string $time, string $utc): void
	{
		$rows = $this->parse(ReportType::EXECUTION, '<taskState><task id="1"><lastUpdateTime>' . $time . '</lastUpdateTime><state>DONE</state></task></taskState>');

		static::assertSame($utc, $rows[0]['updated_at']);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function provideBrokenTimes(): array
	{
		return [
			'something before' => ['x2026-12-24T10:00:00Z'],
			'something behind' => ['2026-12-24T10:00:00Z tomorrow'],
			'no such month'    => ['2026-13-24T10:00:00Z'],
		];
	}

	#[DataProvider('provideBrokenTimes')]
	public function testABrokenTimeIsRefused(string $time): void
	{
		$this->expectException(XmlParsingException::class);
		$this->expectExceptionMessage('An entry of the report has no valid time: ' . $time);

		$this->parse(ReportType::EXECUTION, '<taskState><task id="1"><lastUpdateTime>' . $time . '</lastUpdateTime><state>DONE</state></task></taskState>');
	}

	/**
	 * @return array<string,mixed>
	 * @throws XmlParsingException
	 */
	private function parseDevice(string $content): array
	{
		file_put_contents($this->file, '<report><date> 2026-12-24T10:00:00Z </date><player id="uuid-1"><systemInfo>' . $content . '</systemInfo></player></report>');

		return new ReportParser()->parseDevice($this->file);
	}

	/**
	 * What is outside of a section or in the factory defaults is not in use. Only the first date is the one of the report.
	 *
	 * @throws XmlParsingException
	 */
	public function testThePropertiesOfADevice(): void
	{
		$device = $this->parseDevice(
			'<date>2000-01-01T00:00:00Z</date>' .
			'<hardware id=" cpu "><prop name="cores" value="4"/></hardware>' .
			'<modelInfo><prop name=" model " value=" XMP-2200 "></prop><prop name="serial" value="4711"/><prop name="empty" value=" "/></modelInfo>' .
			'<prop name="outside" value="1"/>' .
			'<factoryDefault><prop name="garlic.default" value="1"/><prop name="volume" value="50"/></factoryDefault>' .
			'<userPref><prop name="garlic.version" value="1.2"/><prop name="volume" value="80"/></userPref>'
		);

		static::assertSame([
			'reported_at' => '2026-12-24 10:00:00',
			'device'      => ['cpu cores' => '4', 'model' => 'XMP-2200', 'serial' => '4711'],
			'player'      => ['garlic.version' => '1.2'],
			'settings'    => ['volume' => '80'],
			'network'     => []
		], $device);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testTheSecretsOfADeviceAreLeftOut(): void
	{
		$secrets = '';
		foreach (['wifi.Password', 'passwd', 'clientSecret', 'ACCESS_TOKEN', 'wlan.psk', 'apiKey', 'keyboard'] as $name)
			$secrets .= '<prop name="' . $name . '" value="x"/><prop name="garlic.' . $name . '" value="x"/>';

		$device = $this->parseDevice('<modelInfo>' . $secrets . '</modelInfo><userPref>' . $secrets . '</userPref>');

		// a keyboard is no key
		static::assertSame(['keyboard' => 'x', 'garlic.keyboard' => 'x'], $device['device']);
		static::assertSame(['garlic.keyboard' => 'x'], $device['player']);
		static::assertSame(['keyboard' => 'x'], $device['settings']);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testTheNetworkOfADevice(): void
	{
		$device = $this->parseDevice(
			'<ip>10.0.0.1</ip>' .
			'<interface id=" eth0 "><type>ethernet</type><ip> 10.0.0.5 </ip><ip>10.0.0.6</ip><mac></mac><speed>1000</speed></interface>' .
			'<interface id="wlan0"/><ip>10.0.0.9</ip>'
		);

		static::assertSame([['id' => ['eth0'], 'type' => ['ethernet'], 'ip' => ['10.0.0.5', '10.0.0.6']], ['id' => ['wlan0']]], $device['network']);
	}

	/**
	 * The errors of libxml are global: older ones do not break a good report, and the ones of a broken report
	 * do not stay for the next who reads XML.
	 *
	 * @throws XmlParsingException
	 */
	public function testTheErrorsOfLibxmlStayApart(): void
	{
		$previous = libxml_use_internal_errors(true);
		try
		{
			simplexml_load_string('<broken');
			static::assertNotSame([], libxml_get_errors());
			static::assertCount(1, $this->parse(ReportType::EXECUTION, '<taskState><task id="1"><lastUpdateTime>2026-12-24T09:00:00Z</lastUpdateTime><state>DONE</state></task></taskState>'));

			try
			{
				$this->parse(ReportType::PLAYLOG, '<contentPlayLog>');
				static::fail('Expected an XmlParsingException');
			}
			catch (XmlParsingException)
			{
				static::assertSame([], libxml_get_errors());
			}

			$this->parse(ReportType::PLAYLOG, '<contentPlayLog/>');
			libxml_use_internal_errors(false);
			new ReportParser()->playerId($this->file);
			static::assertFalse(libxml_use_internal_errors(), 'the setting of the caller is back');
		}
		finally
		{
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
	}
}
